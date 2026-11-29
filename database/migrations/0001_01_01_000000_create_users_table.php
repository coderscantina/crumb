<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->unique();
            $table->string('name', 128);
            $table->unsignedSmallInteger('level')->default(0);
            $table->json('abilities');
            $table->timestamps();
        });

        // The tenant. Everything below a team carries team_id.
        // `template_project_id` is the project new projects start from; no
        // foreign key, because projects are created later, and deleting the
        // project clears it (Project::booted()).
        Schema::create('teams', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 128);
            $table->ulid('template_project_id')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 128);
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('locale', 8)->default('en');
            // E.164, and only ever written once the code texted to it came
            // back: an unverified number is not a route the SMS channel uses.
            $table->string('phone', 24)->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('avatar_path')->nullable();
            // The team the app opens in. Only honoured while a membership in
            // it exists; otherwise the oldest membership wins.
            $table->foreignUlid('current_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->boolean('is_root')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_backup_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        // A person in a team, with their role there. Roles are shared
        // definitions; the assignment is per team.
        Schema::create('memberships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('role_id')->constrained('roles');
            // Set for a client's person: they see that client's projects
            // only. No foreign key, the clients table comes later; deleting
            // a client deletes these memberships with it.
            $table->ulid('client_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['team_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUlid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('invites', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('email');
            $table->foreignUlid('role_id')->constrained('roles')->cascadeOnDelete();
            // The client an invited client person joins; copied to the
            // membership on accept.
            $table->ulid('client_id')->nullable();
            $table->foreignUlid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'email', 'accepted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invites');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('users');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('roles');
    }
};
