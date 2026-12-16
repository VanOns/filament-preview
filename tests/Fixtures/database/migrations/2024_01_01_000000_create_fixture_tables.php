<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('can_access_panels')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('editors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->foreignId('team_id');
            $table->foreignId('user_id');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->string('status')->nullable();
            $table->string('code')->nullable();
            $table->string('subtitle')->nullable();
            $table->string('type')->nullable();
            $table->boolean('is_featured')->default(false);
            // A column the form has no field for.
            $table->unsignedInteger('views')->nullable();
            $table->json('meta')->nullable();
            $table->json('blocks')->nullable();
            $table->json('faq')->nullable();
            $table->json('link')->nullable();
            $table->text('intro')->nullable();
            $table->text('body')->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id');
            $table->string('heading')->nullable();
            $table->string('locked')->nullable();
            $table->boolean('archived')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('seo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id');
            $table->string('description')->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('post_tag', function (Blueprint $table) {
            $table->foreignId('post_id');
            $table->foreignId('tag_id');
        });
    }
};
