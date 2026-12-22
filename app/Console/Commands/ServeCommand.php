<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand as LaravelServeCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'serve')]
class ServeCommand extends LaravelServeCommand
{
    protected function serverCommand(): array
    {
        // PHP parses multipart bodies before Laravel boots. A single Project Plan
        // with two bidders and three SOAs already needs 21 file slots.
        $command = parent::serverCommand();
        $limit = max(64, (int) ini_get('max_file_uploads'));
        array_splice($command, 1, 0, ['-d', 'max_file_uploads='.$limit]);

        return $command;
    }
}
