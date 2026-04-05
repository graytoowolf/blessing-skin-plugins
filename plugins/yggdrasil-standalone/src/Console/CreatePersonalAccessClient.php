<?php

namespace LittleSkin\YggdrasilStandalone\Console;

use Illuminate\Console\Command;
use Laravel\Passport\ClientRepository;

class CreatePersonalAccessClient extends Command
{
    protected $signature = 'yggc:create-personal-access-client {--name=Yggdrasil Standalone Shared Client : The name of the client} {--owner=1 : The owner of the client}';
    protected $description = 'Create a new personal access client for Yggdrasil Standalone.';

    public function handle(ClientRepository $clients): void
    {
        if ($clients->getPersonalAccessClientId()) {
            if (!$this->confirm('You have already set Personal Access Client ID in your .env file. Do you still want to create a new client?')) {
                $this->info('Cancelled.');

                return;
            }
        }

        $client = $clients->createPersonalAccessClient(
            $this->option('owner'),
            $this->option('name'),
            option('site_url').'/yggc/callback'
        );

        $this->info('Personal Access Client has been created successfully.');
        $this->line('<comment>Client ID:</comment> '.$client->id);
        $this->info('Please set it in your .env file as <comment>PASSPORT_PERSONAL_ACCESS_CLIENT_ID</comment>:');
        $this->line('PASSPORT_PERSONAL_ACCESS_CLIENT_ID='.$client->id);
    }
}
