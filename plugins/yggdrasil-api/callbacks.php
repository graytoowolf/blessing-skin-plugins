<?php

require __DIR__.'/src/Utils/helpers.php';

use Illuminate\Support\Str;

return [
    App\Events\PluginWasEnabled::class => function () {
        if (!Schema::hasTable('uuid')) {
            Schema::create('uuid', function ($table) {
                $table->increments('id');
                $table->string('name');
                $table->string('uuid', 255);
            });
        }

        if (!Schema::hasTable('ygg_log')) {
            Schema::create('ygg_log', function ($table) {
                $table->increments('id');
                $table->string('action');
                $table->string('email');
                $table->string('name');
                $table->string('parameters')->default('');
                $table->string('user_agent');
                $table->string('ip')->default('');
                $table->dateTime('time');
            });
        }

        if (!Schema::hasTable('servers')) {
            Schema::create('servers', function ($table) {
                $table->increments('id');
                $table->string('name');
                $table->text('description')->nullable();
                $table->enum('join_mode', ['free_join', 'approval_required'])->default('free_join');
                $table->boolean('require_server_for_join')->default(false);
                $table->integer('owner_id')->unsigned();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (Schema::hasTable('servers') && !Schema::hasColumn('servers', 'require_server_for_join')) {
            Schema::table('servers', function ($table) {
                $table->boolean('require_server_for_join')->default(false);
            });
        }

        if (!Schema::hasTable('server_members')) {
            Schema::create('server_members', function ($table) {
                $table->increments('id');
                $table->integer('server_id')->unsigned();
                $table->integer('user_id')->unsigned();
                $table->enum('role', ['owner', 'admin', 'member'])->default('member');
                $table->enum('status', ['normal', 'banned'])->default('normal');
                $table->string('ban_reason')->nullable();
                $table->timestamp('banned_at')->nullable();
                $table->integer('banned_by')->unsigned()->nullable();
                $table->timestamp('joined_at')->useCurrent();
                $table->unique(['server_id', 'user_id']);
            });
        }

        if (Schema::hasTable('server_members')) {
            $doctrineTable = Schema::getConnection()->getDoctrineSchemaManager()->listTableDetails('server_members');
            $doctrineColumn = $doctrineTable->getColumn('role');
            $currentValues = method_exists($doctrineColumn, 'getValues') ? $doctrineColumn->getValues() : [];
            if (!in_array('owner', $currentValues)) {
                Schema::table('server_members', function ($table) {
                    $table->enum('role', ['owner', 'admin', 'member'])->default('member')->change();
                });
            }
        }

        if (!Schema::hasTable('server_invites')) {
            Schema::create('server_invites', function ($table) {
                $table->increments('id');
                $table->integer('server_id')->unsigned();
                $table->string('code', 32);
                $table->integer('created_by')->unsigned();
                $table->timestamp('expires_at')->nullable();
                $table->integer('max_uses')->nullable();
                $table->integer('used_count')->default(0);
            });
        }

        if (!Schema::hasTable('server_applications')) {
            Schema::create('server_applications', function ($table) {
                $table->increments('id');
                $table->integer('server_id')->unsigned();
                $table->integer('user_id')->unsigned();
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->timestamp('applied_at')->useCurrent();
                $table->integer('reviewed_by')->unsigned()->nullable();
                $table->timestamp('reviewed_at')->nullable();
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
            'ygg_enable_mojang' => 'true',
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

        if (DB::table('uuid')->count() > 0 && !Option::get('ygg_uuid_algorithm')) {
            Option::set('ygg_uuid_algorithm', 'v4');
        }

        if (option('ygg_private_key') == '') {
            option(['ygg_private_key' => ygg_generate_rsa_keys()['private']]);
        }

        if (!config('jwt.secret')) {
            $key = Str::random(64);
            config(['jwt.secret' => $key]);

            $path = app()->environmentFilePath();
            $content = file_get_contents($path);
            file_put_contents($path, $content.PHP_EOL.'JWT_SECRET='.$key);
        }
    },
];
