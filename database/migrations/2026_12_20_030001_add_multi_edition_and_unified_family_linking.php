<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
            if (Schema::hasTable('events')) {
                Schema::table('events', function (Blueprint $table) {
                    if (! Schema::hasColumn('events', 'edition_year')) {
                        $table->unsignedSmallInteger('edition_year')->nullable()->after('code');
                    }
                    if (! Schema::hasColumn('events', 'edition_label')) {
                        $table->string('edition_label', 60)->nullable()->after('edition_year');
                    }
                });

                $events = DB::table('events')->get();
                foreach ($events as $event) {
                    $year = null;
                    if (preg_match('/(20\d{2})/', (string) ($event->name ?? ''), $m)) {
                        $year = (int) $m[1];
                    } elseif (! empty($event->start_at)) {
                        $year = (int) date('Y', strtotime((string) $event->start_at));
                    }
                    $year = $year ?: (int) now()->format('Y');

                    DB::table('events')
                        ->where('id', $event->id)
                        ->update([
                            'edition_year' => $event->edition_year ?: $year,
                            'edition_label' => $event->edition_label ?: ("Edisi {$year}"),
                        ]);
                }
            }

        if (Schema::hasTable('site_settings') && ! Schema::hasColumn('site_settings', 'event_id')) {
            Schema::table('site_settings', function (Blueprint $table) {
                $table->dropUnique('site_settings_key_unique');
                $table->foreignId('event_id')->nullable()->after('id')->constrained('events')->cascadeOnDelete();
                $table->unique(['event_id', 'key'], 'site_settings_event_key_unique');
            });

            $activeEventId = DB::table('events')->where('is_active', true)->value('id')
                ?? DB::table('events')->orderBy('id')->value('id');

            if ($activeEventId) {
                DB::table('site_settings')
                    ->where('group', '!=', 'env')
                    ->update(['event_id' => $activeEventId]);
            }
        }

        if (! Schema::hasTable('family_user')) {
            Schema::create('family_user', function (Blueprint $table) {
                $table->id();
                $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('relationship_label', 40)->nullable();
                $table->timestamp('linked_at')->nullable();
                $table->timestamps();

                $table->unique(['family_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('family_user');

        if (Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'event_id')) {
            Schema::table('site_settings', function (Blueprint $table) {
                $table->dropUnique('site_settings_event_key_unique');
                $table->dropConstrainedForeignId('event_id');
                $table->unique('key', 'site_settings_key_unique');
            });
        }

        if (Schema::hasTable('events')) {
            Schema::table('events', function (Blueprint $table) {
                if (Schema::hasColumn('events', 'edition_label')) {
                    $table->dropColumn('edition_label');
                }
                if (Schema::hasColumn('events', 'edition_year')) {
                    $table->dropColumn('edition_year');
                }
            });
        }
    }
};
