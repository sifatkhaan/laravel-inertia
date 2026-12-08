<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests should not depend on a built Vite manifest.
        $this->withoutVite();

        // Tests never touch real files: uploads, NID photos and backups go to throw-away folders.
        foreach (['public', 'originals', 'kyc', 'backups'] as $disk) {
            Storage::fake($disk);
        }
    }
}
