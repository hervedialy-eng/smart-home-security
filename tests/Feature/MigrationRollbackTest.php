<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationRollbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_frigate_columns_migration_can_be_rolled_back_and_reapplied()
    {
        Artisan::call('migrate:rollback', ['--step' => 1]);
        $this->assertFalse(Schema::hasColumn('events', 'objects'));
        $this->assertFalse(Schema::hasColumn('events', 'evidence_protected'));

        Artisan::call('migrate');
        $this->assertTrue(Schema::hasColumn('events', 'evidence_protected'));
    }
}
