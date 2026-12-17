<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ticket_upgrade_rules') || ! Schema::hasTable('ticket_tiers')) {
            return;
        }

        $tiers = DB::table('ticket_tiers')->pluck('code', 'id');

        $rules = DB::table('ticket_upgrade_rules')->get(['id', 'from_tier_id', 'to_tier_id']);
        foreach ($rules as $rule) {
            $from = $tiers->get($rule->from_tier_id);
            $to = $tiers->get($rule->to_tier_id);

            $allowed = ($from === 'FESTIVAL' && in_array($to, ['VIP2', 'VIP1'], true))
                || ($from === 'VIP2' && $to === 'VIP1');

            if (! $allowed) {
                DB::table('ticket_upgrade_rules')->where('id', $rule->id)->delete();
            }
        }
    }

    public function down(): void
    {
        //
    }
};
