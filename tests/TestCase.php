<?php

namespace Tests;

use App\Enums\WordsStatus;
use App\Llm\LlmProvider;
use App\Llm\ProviderRegistry;
use App\Models\Project;
use App\Models\Prompt;
use App\RateLimiting\ProviderLimiter;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Тесты не ходят в настоящие нейросети и не тратят лимит.
        Http::preventStrayRequests();

        // И не кладут задачи в настоящий Redis: их выполнили бы рабочие воркеры.
        config(['queue.connections.redis.driver' => 'sync', 'queue.connections.redis-long.driver' => 'sync']);
    }

    public function createApplication()
    {
        $app = parent::createApplication();

        // Тесты очищают базу, поэтому рабочую не должны открыть ни при какой ошибке в настройках.
        // Имя спрашиваем у самого соединения: его задаёт не только DB_DATABASE, но и DB_URL.
        $database = $app['db']->connection()->getDatabaseName();

        if (! str_ends_with($database, '_test')) {
            throw new LogicException("Тесты запущены на базе [{$database}], а должны на тестовой.");
        }

        return $app;
    }

    /** Регистрирует нейросеть для теста так же, как LlmServiceProvider регистрирует настоящие. */
    protected function useProvider(string $name, LlmProvider $provider): void
    {
        $this->useProviders([$name => $provider]);
    }

    /** @param array<string, LlmProvider> $providers */
    protected function useProviders(array $providers): void
    {
        foreach (array_keys($providers) as $name) {
            config(["llm.providers.{$name}" => ['enabled' => true, 'limits' => ['per_minute' => 100, 'per_day' => 100]]]);
        }

        $this->app->bind(ProviderRegistry::class, fn () => new ProviderRegistry(
            $providers,
            $this->app->make(ProviderLimiter::class),
        ));
    }

    /** @param list<string> $prompts */
    protected function createProject(array $prompts = ['Где купить куртку?', 'Какой пуховик выбрать?']): Project
    {
        $project = Project::create([
            'brand' => 'Северный Ветер',
            'domain' => 'sever-veter.ru',
            'words_status' => WordsStatus::Unavailable,
        ]);

        foreach ($prompts as $text) {
            $project->prompts()->create(Prompt::prepare($text, $project->profile()));
        }

        return $project;
    }
}
