<?php

namespace App\Host\Infrastructure;

final class Silenced
{
    public function run(string $path): void
    {
        $content = @file_get_contents($path);
        @trigger_error('Deprecated.', E_USER_DEPRECATED);
        @trigger_error(message: 'Deprecated.', error_level: E_USER_DEPRECATED);
        @trigger_error('Warning.', E_USER_WARNING);
        @trigger_error('Notice.');
        $value = @$undefined;
    }
}
