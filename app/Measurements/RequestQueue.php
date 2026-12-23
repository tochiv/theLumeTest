<?php

namespace App\Measurements;

use App\Enums\RequestStatus;
use App\Jobs\ParseResponseJob;
use App\Llm\LlmResponse;
use App\Models\ProviderRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Очередь запросов к нейросетям. Живёт в Postgres, поэтому переживает любые падения.
 *
 * Все переходы между статусами и правила повторов собраны здесь:
 * pending → queued → processing → done или failed, а при паузе или повторе снова pending.
 */
final class RequestQueue
{
    /**
     * Забирает запросы, которым пора выполняться, чтобы поставить на них задачи.
     *
     * @return list<int>
     */
    public function take(string $provider, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        return DB::transaction(function () use ($provider, $limit) {
            $ids = $this->inStatus($provider, RequestStatus::Pending)
                ->where('available_at', '<=', now())
                ->orderBy('available_at')
                ->orderBy('id')
                ->limit($limit)
                // Второй диспетчер пропустит эти строки и возьмёт следующие.
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();

            ProviderRequest::whereKey($ids)->update([
                'status' => RequestStatus::Queued,
                'available_at' => now()->addSeconds(config('measurement.lease.queued')),
            ]);

            return $ids;
        });
    }

    /** Сколько задач уже стоит в очереди и ждёт воркера. */
    public function queued(string $provider): int
    {
        return $this->inStatus($provider, RequestStatus::Queued)->count();
    }

    /** Захватывает запрос. Null значит, что его уже взял другой воркер или он давно закончен. */
    public function start(int $id): ?ProviderRequest
    {
        $started = ProviderRequest::whereKey($id)
            ->where('status', RequestStatus::Queued)
            ->update([
                'status' => RequestStatus::Processing,
                'available_at' => now()->addSeconds(config('measurement.lease.processing')),
            ]);

        return $started === 1 ? ProviderRequest::with('prompt')->find($id) : null;
    }

    /** Ответ и статус пишутся вместе: не бывает ни готового запроса без ответа, ни второго ответа. */
    public function finish(ProviderRequest $request, LlmResponse $answer): void
    {
        DB::transaction(function () use ($request, $answer) {
            $response = $request->response()->createOrFirst([], [
                'measurement_id' => $request->measurement_id,
                'provider' => $request->provider,
                'model' => $answer->model,
                'text' => $answer->text,
                'sources' => $answer->sources,
            ]);

            $request->update(['status' => RequestStatus::Done, 'finished_at' => now()]);

            ParseResponseJob::dispatch($response);
        });
    }

    /** Лимит исчерпан. Это не ошибка, просто ждём. */
    public function postpone(ProviderRequest $request, int $seconds): void
    {
        $this->move($request, [
            'status' => RequestStatus::Pending,
            'available_at' => now()->addSeconds($seconds),
        ]);
    }

    /** Сбой: повторяем с паузой, пока паузы в конфиге не закончатся. */
    public function retryOrFail(ProviderRequest $request, string $reason): void
    {
        $pause = config('measurement.retry_pauses')[$request->error_count] ?? null;

        if ($pause === null) {
            $this->reject($request, $reason);

            return;
        }

        $this->move($request, [
            'status' => RequestStatus::Pending,
            'available_at' => now()->addSeconds($pause),
            'error_count' => $request->error_count + 1,
            'last_error' => $reason,
        ]);
    }

    /** Повторять бессмысленно. */
    public function reject(ProviderRequest $request, string $reason): void
    {
        $this->move($request, [
            'status' => RequestStatus::Failed,
            'finished_at' => now(),
            'error_count' => $request->error_count + 1,
            'last_error' => $reason,
        ]);
    }

    /** Возвращает запросы, задачи которых никто не взял: воркеры не запущены или Redis потерял очередь. */
    public function returnUntaken(string $provider): int
    {
        return $this->inStatus($provider, RequestStatus::Queued)
            ->where('available_at', '<=', now())
            ->update(['status' => RequestStatus::Pending]);
    }

    /**
     * Возвращает запросы упавших воркеров. Считаем это ошибкой, иначе запрос, который каждый раз
     * роняет воркер, крутился бы вечно.
     */
    public function returnAbandoned(string $provider): void
    {
        $this->inStatus($provider, RequestStatus::Processing)
            ->where('available_at', '<=', now())
            ->get()
            ->each(fn (ProviderRequest $request) => $this->retryOrFail($request, __('measurement.worker_crashed')));
    }

    private function inStatus(string $provider, RequestStatus $status): Builder
    {
        return ProviderRequest::query()->where('provider', $provider)->where('status', $status);
    }

    /** Меняет запрос, только если он ещё в работе: опоздавшая ошибка не должна открыть законченный. */
    private function move(ProviderRequest $request, array $changes): void
    {
        ProviderRequest::whereKey($request->id)
            ->where('status', RequestStatus::Processing)
            ->update($changes);
    }
}
