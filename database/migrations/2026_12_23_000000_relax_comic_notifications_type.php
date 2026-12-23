<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Drop duplicate rows first so the unique index can be added:
        // keep the lowest id per (user_id, type, resource_type,
        // comic_vine_id). Only rows with non-null key columns are
        // constrained by the index, so only those are deduped.
        DB::statement('
            DELETE FROM comic_notifications
            WHERE resource_type IS NOT NULL
              AND comic_vine_id IS NOT NULL
              AND id NOT IN (
                  SELECT MIN(id) FROM comic_notifications
                  WHERE resource_type IS NOT NULL
                    AND comic_vine_id IS NOT NULL
                  GROUP BY user_id, type, resource_type, comic_vine_id
              )
        ');

        if (DB::connection()->getDriverName() === 'pgsql') {
            // The original enum column carried an inline CHECK
            // constraint (comic_notifications_type_check). ALTER
            // COLUMN TYPE alone leaves it in place, so new_this_week
            // would still be rejected on pgsql. At this point the
            // enum check is the only CHECK constraint on the table,
            // so drop every CHECK constraint on it. SQLite needs no
            // such step: its column change rebuilds the table.
            DB::statement(<<<'SQL'
                DO $$
                DECLARE c record;
                BEGIN
                    FOR c IN
                        SELECT conname
                        FROM pg_constraint
                        WHERE conrelid = 'comic_notifications'::regclass
                          AND contype = 'c'
                    LOOP
                        EXECUTE 'ALTER TABLE comic_notifications DROP CONSTRAINT ' || quote_ident(c.conname);
                    END LOOP;
                END $$;
SQL);
        }

        Schema::table('comic_notifications', function (Blueprint $table) {
            // enum(released_today, upcoming) -> string(32), so new
            // notification types need no further migration.
            $table->string('type', 32)->change();

            $table->unique(
                ['user_id', 'type', 'resource_type', 'comic_vine_id'],
                'comic_notifications_dedupe_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comic_notifications', function (Blueprint $table) {
            $table->dropUnique('comic_notifications_dedupe_unique');

            // The type column stays a string(32); the old enum values
            // remain valid strings, so no column change back.
        });
    }
};
