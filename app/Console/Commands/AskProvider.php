<?php

namespace App\Console\Commands;

use App\Llm\Exceptions\LlmException;
use App\Llm\ProviderRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('llm:ask {provider : имя нейросети} {prompt} {--search : искать ответ в интернете и показать источники}')]
#[Description('Задать один вопрос нейросети, например чтобы проверить ключ')]
class AskProvider extends Command
{
    public function handle(ProviderRegistry $providers): int
    {
        try {
            $response = $providers->get($this->argument('provider'))->ask($this->argument('prompt'), (bool) $this->option('search'));
        } catch (LlmException|InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line($response->text);

        foreach ($response->sources as $url) {
            $this->comment(__('llm.source', ['url' => $url]));
        }

        return self::SUCCESS;
    }
}
