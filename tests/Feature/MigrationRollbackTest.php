<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationRollbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_migration_can_be_rolled_back_and_reapplied()
    {
        $this->assertSame(0, Artisan::call('migrate:reset'));
        $this->assertFalse(Schema::hasTable('events'));
        $this->assertFalse(Schema::hasTable('cameras'));

        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertTrue(Schema::hasColumn('events', 'evidence_protected'));
        $this->assertTrue(Schema::hasColumn('cameras', 'frigate_reported'));
    }
}
