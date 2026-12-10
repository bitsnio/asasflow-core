<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // @asasflow:columns:start
            $table->foreignId('tenant_id')->index();
            $table->foreignId('site_id')->nullable()->index();
            $table->string('firstName', 100);
            $table->string('lastName', 100);
            $table->string('email', 255);
            $table->string('password', 255)->nullable();
            // @asasflow:columns:end
            $table->dateTime('email_verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'email'], 'users_tenant_id_email_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
