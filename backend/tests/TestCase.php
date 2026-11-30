<?php

namespace Tests;

use App\Models\Admin;
use App\Models\University;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The code <-> id map of academic years lives in a static: each test starts clean.
        \App\Models\AcademicYear::flushMap();
    }

    protected function makeAdmin(string $role = 'super_admin', array $attributes = []): Admin
    {
        return Admin::forceCreate($attributes + [
            'full_name' => ucfirst($role).' '.Str::random(4),
            'email' => Str::random(8).'@test.local',
            'password' => Hash::make('secret123'),
            'role' => $role,
        ])->refresh(); // load DB defaults (is_active = true), like a real request would
    }

    protected function actingAsAdmin(string $role = 'super_admin', array $attributes = []): Admin
    {
        $admin = $this->makeAdmin($role, $attributes);
        Sanctum::actingAs($admin, ['*'], 'admin');

        return $admin;
    }

    protected function makeUniversity(array $attributes = []): University
    {
        return University::create($attributes + [
            'name' => 'Test University',
            'city' => 'Damascus',
            'prefix' => strtoupper(Str::random(3)),
        ]);
    }
}
