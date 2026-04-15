<?php

require __DIR__ . '/src/Utils/helpers.php';

use App\Events\PluginWasDisabled;
use App\Events\PluginWasEnabled;
use App\Models\Scope;
use App\Services\Facades\Option;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use YggdrasilStandalone\Scope as OpenIDScope;

return [
    PluginWasEnabled::class => function () {
        $scopes = [
            'openid' => 'YggdrasilStandalone::scopes.openid',
            'profile' => 'YggdrasilStandalone::scopes.profile',
            'email' => 'YggdrasilStandalone::scopes.email',
            'offline_access' => 'YggdrasilStandalone::scopes.offline-access',
            'Yggdrasil.PlayerProfiles.Read' => 'YggdrasilStandalone::scopes.player-profiles.read',
            'Yggdrasil.PlayerProfiles.Select' => 'YggdrasilStandalone::scopes.player-profiles.select',
            'Yggdrasil.Server.Join' => 'YggdrasilStandalone::scopes.server.join',
        ];

        foreach ($scopes as $name => $description) {
            if (!Scope::where('name', $name)->exists()) {
                Scope::create(['name' => $name, 'description' => $description]);
            }
        }

        if (!Schema::hasTable('uuid')) {
            Schema::create('uuid', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('pid')->unique();
                $table->foreign('pid')->references('pid')->on('players')->cascadeOnDelete();
                $table->string('name')->unique();
                $table->string('uuid', 255)->unique();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ygg_log')) {
            Schema::create('ygg_log', function (Blueprint $table) {
                $table->increments('id');
                $table->string('action');
                $table->integer('user_id');
                $table->integer('player_id');
                $table->string('parameters', 2048)->default('');
                $table->string('ip')->default('');
                $table->dateTime('time');
            });
        }

        if (!Schema::hasTable('code_id_to_uuid')) {
            Schema::create('code_id_to_uuid', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code_id')->unique();
                $table->foreign('code_id')->references('id')->on('oauth_auth_codes')->cascadeOnDelete();
                $table->string('uuid');
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('oauth_device_codes')) {
            Schema::create('oauth_device_codes', function (Blueprint $table) {
                $table->string('id', 36)->primary();
                $table->string('user_code', 16)->unique();
                $table->string('device_code', 64)->unique();
                $table->unsignedBigInteger('client_id');
                $table->text('scopes')->nullable();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('selected_profile', 36)->nullable();
                $table->boolean('revoked')->default(false);
                $table->dateTime('expires_at');
                $table->timestamps();

                $table->index('client_id');
                $table->index('user_id');
                $table->index('expires_at');
            });
        }

        if (Schema::hasTable('oauth_refresh_tokens') && !Schema::hasColumn('oauth_refresh_tokens', 'selected_profile')) {
            Schema::table('oauth_refresh_tokens', function (Blueprint $table) {
                $table->string('selected_profile', 36)->nullable()->after('expires_at');
            });
        }

        $items = [
            'ygg_uuid_algorithm' => 'v3',
            'ygg_token_expire_1' => '259200',
            'ygg_token_expire_2' => '604800',
            'ygg_tokens_limit' => '10',
            'ygg_rate_limit' => '1000',
            'ygg_skin_domain' => '',
            'ygg_search_profile_max' => '5',
            'ygg_private_key' => '',
            'ygg_show_config_section' => 'true',
            'ygg_show_activities_section' => 'true',
            'ygg_enable_ali' => 'true',
            'ygg_disable_authserver' => 'false',
        ];

        foreach ($items as $key => $value) {
            if (!Option::get($key)) {
                Option::set($key, $value);
            }
        }

        $originalDefaultValue = [
            'ygg_token_expire_1' => '600',
            'ygg_token_expire_2' => '1200',
        ];

        foreach ($originalDefaultValue as $key => $value) {
            if (Option::get($key) == $value) {
                Option::set($key, $items[$key]);
            }
        }

        if (!env('YGG_VERBOSE_LOG')) {
            @unlink(storage_path('logs/yggdrasil.log'));
        }

        if (\DB::table('uuid')->count() > 0 && !Option::get('ygg_uuid_algorithm')) {
            Option::set('ygg_uuid_algorithm', 'v4');
        }

        if (option('ygg_private_key') == '') {
            option(['ygg_private_key' => ygg_generate_rsa_keys()['private']]);
        }
    },

    PluginWasDisabled::class => function () {
        Scope::whereIn('name', OpenIDScope::getAllScopes())->get()->each->delete();
    },
];
