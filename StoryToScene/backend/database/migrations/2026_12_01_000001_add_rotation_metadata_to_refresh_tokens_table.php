<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table): void {
            $table->dateTime('family_expires_at')->nullable();
            $table->unsignedBigInteger('replaced_by')->nullable();
            $table->foreign('replaced_by')->references('id')->on('refresh_tokens');
        });

        $familyTtlDays = (int) config('auth_tokens.family_ttl_days', 30);
        $families = DB::table('refresh_tokens')
            ->whereNull('family_expires_at')
            ->select('family_id')
            ->selectRaw('MIN(created_at) AS first_created_at')
            ->groupBy('family_id')
            ->get();

        foreach ($families as $family) {
            $firstCreatedAt = $family->first_created_at === null
                ? now()
                : Carbon::parse($family->first_created_at);

            DB::table('refresh_tokens')
                ->where('family_id', $family->family_id)
                ->update(['family_expires_at' => $firstCreatedAt->addDays($familyTtlDays)]);
        }
    }

    public function down(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table): void {
            $table->dropForeign(['replaced_by']);
            $table->dropColumn(['family_expires_at', 'replaced_by']);
        });
    }
};
