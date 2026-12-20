<?php

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
    })
    ->in('Feature');

/** Токен демо-сценария. */
function token(int $scenario): string
{
    return DemoSeeder::TOKENS[$scenario];
}
