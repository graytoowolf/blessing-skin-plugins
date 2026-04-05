<?php

namespace LittleSkin\YggdrasilStandalone\Console;

use Illuminate\Console\Command;

class FixUUIDTable extends Command
{
    protected $signature = 'yggc:fix-uuid-table';
    protected $description = 'Fix UUID table data integrity.';

    public function handle(): void
    {
        $this->info('Checking UUID table...');

        $orphans = \DB::table('uuid')
            ->leftJoin('players', 'uuid.pid', '=', 'players.pid')
            ->whereNull('players.pid')
            ->count();

        if ($orphans > 0) {
            $this->warn("Found {$orphans} orphaned UUID records (no matching player). Removing...");
            \DB::table('uuid')
                ->leftJoin('players', 'uuid.pid', '=', 'players.pid')
                ->whereNull('players.pid')
                ->delete();
            $this->info('Orphaned records removed.');
        }

        $duplicates = \DB::table('uuid')
            ->select('name', \DB::raw('COUNT(*) as cnt'))
            ->groupBy('name')
            ->having('cnt', '>', 1)
            ->count();

        if ($duplicates > 0) {
            $this->warn("Found {$duplicates} duplicate name entries. Keeping latest...");
            $duplicateNames = \DB::table('uuid')
                ->select('name', \DB::raw('MAX(id) as keep_id'))
                ->groupBy('name')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('keep_id', 'name');

            foreach (\DB::table('uuid')->whereNotIn('id', $duplicateNames->values())->whereIn('name', $duplicateNames->keys())->get() as $row) {
                \DB::table('uuid')->where('id', $row->id)->delete();
            }
            $this->info('Duplicate entries resolved.');
        }

        $this->info('UUID table check complete.');
    }
}
