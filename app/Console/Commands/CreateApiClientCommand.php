<?php

namespace App\Console\Commands;

use App\Models\ApiClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateApiClientCommand extends Command
{
    protected $signature = 'scraper:api-client {name : Nama client, mis. "JANETA Core"} {--ip=* : IP/CIDR yang diizinkan (boleh berulang)}';

    protected $description = 'Buat API key untuk client (ditampilkan sekali saja)';

    public function handle(): int
    {
        $key = 'jns_'.Str::random(48);
        $client = ApiClient::create([
            'name' => $this->argument('name'),
            'key_hash' => hash('sha256', $key),
            'allowed_ips' => $this->option('ip') ?: null,
        ]);

        $this->info("API client #{$client->id} dibuat.");
        $this->line('API KEY (simpan sekarang, tidak bisa dilihat lagi):');
        $this->warn($key);

        return self::SUCCESS;
    }
}
