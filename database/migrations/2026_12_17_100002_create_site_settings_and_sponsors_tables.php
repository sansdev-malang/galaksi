<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_settings')) {
            Schema::create('site_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->string('group', 40)->index();
                $table->longText('value')->nullable();
                $table->boolean('is_secret')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sponsors')) {
            Schema::create('sponsors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('tier_type', 20)->default('partner'); // main | partner
                $table->string('role_label', 120)->nullable();
                $table->string('image_path', 255);
                $table->string('website_url', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('menu_items', 'image_path')) {
            Schema::table('menu_items', function (Blueprint $table) {
                $table->string('image_path', 255)->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsors');
        Schema::dropIfExists('site_settings');
    }
};
