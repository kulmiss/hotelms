<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rolling back a migration (the rollback plan): MySQL drops a foreign key's own index when a bigger
 * index starting with the same column is added, and then refuses to drop that bigger index.
 * So before dropping it, give the foreign key column its own index back when no other index starts with it.
 */
class Indexes
{
    /** @param string|list<string> $index the index name, or its columns (Laravel's default name) */
    public static function drop(string $table, string|array $index, string $column = 'hotel_id'): void
    {
        $name = is_array($index) ? strtolower($table.'_'.implode('_', $index).'_index') : $index;
        $other = collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] !== $name && ($i['columns'][0] ?? null) === $column);
        $needed = collect(Schema::getForeignKeys($table))->contains(fn ($fk) => ($fk['columns'][0] ?? null) === $column);
        Schema::table($table, function (Blueprint $t) use ($other, $needed, $name, $column) {
            if ($needed && ! $other) {
                $t->index($column);
            }
            $t->dropIndex($name);
        });
    }
}
