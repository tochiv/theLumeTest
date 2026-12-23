<?php

namespace App\Exceptions;

use RuntimeException;

/** Замер запустить нельзя. Сообщение объясняет человеку, что исправить. */
final class CannotStartMeasurement extends RuntimeException
{
    public static function providersDisabled(): self
    {
        return new self(__('measurement.providers_disabled'));
    }

    public static function providerNotReady(string $provider): self
    {
        return new self(__('measurement.provider_not_ready', ['provider' => $provider]));
    }

    public static function importRunning(): self
    {
        return new self(__('measurement.import_running'));
    }

    public static function importPartial(): self
    {
        return new self(__('measurement.import_partial'));
    }

    public static function noPrompts(): self
    {
        return new self(__('measurement.no_prompts'));
    }
}
