<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
   
    public function register(): void
    {
        if (! defined('OCI_DEFAULT')) {
            define('OCI_DEFAULT', 0);
        }
    }

  
    public function boot(): void
    {
        //
    }
}
