<?php

namespace App\View;

use Illuminate\View\Compilers\BladeCompiler;

class WindowsBladeCompiler extends BladeCompiler
{
    public function getCompiledPath($path)
    {
        // Artisan passes native paths while the view finder can use both separators.
        return parent::getCompiledPath(str_replace('/', '\\', $path));
    }
}
