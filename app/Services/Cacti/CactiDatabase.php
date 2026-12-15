<?php

namespace App\\Services\\Cacti;

use Illuminate\\Database\\Connection;
use Illuminate\\Support\\Facades\\DB;
use RuntimeException;

class CactiDatabase
{
    private ?Connection $connection = null;

    public function connection(): Connection
    {
        if (! config('cacti.enabled')) {
            throw new RuntimeException('Integrasi Cacti belum diaktifkan.');
        }

        if ($this->connection) {
            return $this->connection;
        }

        $name = 'cacti_readonly';
        config(['database.connections.'.$name => config('cacti.database')]);

        return $this->connection = DB::connection($name);
    }

    public function hasTable(string $table): bool
    {
        return $this->connection()->getSchemaBuilder()->hasTable($table);
    }

    public function columns(string $table): array
    {
        return $this->connection()->getSchemaBuilder()->getColumnListing($table);
    }
}
