<?php

declare(strict_types=1);

/*
 * Sunrice AI assistant. API keys belong in .env only; nothing here is shown
 * in the admin. See README.md for every key.
 */
return [

    // The kill switch: false hides nothing but refuses every chat request with a clear message.
    'enabled' => (bool) env('AI_ASSISTANT_ENABLED', true),

    /*
     * Providers the assistant may use, by a name of your choice. The driver
     * is a laravel/ai driver: openrouter, openai, anthropic, gemini, groq,
     * mistral, deepseek, xai, ollama, or openai-compatible for any server
     * speaking the OpenAI chat API at "url". A provider without a key is
     * skipped (except ollama). Keys belong in .env only.
     */
    'providers' => [
        'openrouter' => [
            'driver' => 'openrouter',
            'key' => env('OPENROUTER_API_KEY'),
            'url' => env('OPENROUTER_URL', 'https://openrouter.ai/api/v1'),
        ],
        // Meta's own Model API (Muse models), OpenAI-compatible chat completions with tools and streaming.
        'meta' => [
            'driver' => 'openai-compatible',
            'key' => env('META_API_KEY'),
            'url' => env('META_API_URL', 'https://api.meta.ai/v1'),
        ],
        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
        ],
        'anthropic' => [
            'driver' => 'anthropic',
            'key' => env('ANTHROPIC_API_KEY'),
        ],
        'compatible' => [
            'driver' => 'openai-compatible',
            'key' => env('AI_ASSISTANT_COMPATIBLE_KEY'),
            'url' => env('AI_ASSISTANT_COMPATIBLE_URL'),
        ],
    ],

    // The tier used unless the admin picks another (a key of "tiers").
    'default' => env('AI_ASSISTANT_TIER', 'general'),

    /*
     * Tiers the admin can choose from, by their label only: model names are
     * never shown in the chat (the request log, behind its permission, shows
     * the real provider and model). With one tier the picker is hidden.
     *
     * Each tier is a provider (a name from "providers") and that provider's
     * model id, then fallbacks tried in order when it is rate limited, down
     * or out of credit before the first word of a reply. Fallbacks may use
     * other providers. Limits per admin apply whatever the tier.
     */
    'tiers' => [
        'general' => [
            'label' => 'General',
            'provider' => env('AI_ASSISTANT_PROVIDER', 'openrouter'),
            'model' => env('AI_ASSISTANT_MODEL', 'meta/muse-ember-1.1:free'),
            'fallbacks' => [
                ['provider' => 'openrouter', 'model' => 'openai/gpt-6.2-sol'],
                ['provider' => 'openrouter', 'model' => 'google/gemini-4-hydrogen'],
            ],
        ],

        // More tiers, for example (OpenRouter model ids):
        //
        // 'fast' => [
        //     'label' => 'Fast',
        //     'provider' => 'openrouter',
        //     'model' => 'meta/muse-ember-1.1:free',
        //     'fallbacks' => [['provider' => 'openrouter', 'model' => 'anthropic/claude-haiku-5.5']],
        // ],
        // 'general' => [
        //     'label' => 'General',
        //     'provider' => 'openrouter',
        //     'model' => 'anthropic/claude-sonnet-5.5',
        //     'fallbacks' => [['provider' => 'openrouter', 'model' => 'openai/gpt-6.2-sol']],
        // ],
        // 'smart' => [
        //     'label' => 'Smart',
        //     'provider' => 'openrouter',
        //     'model' => 'anthropic/claude-opus-5.5',
        //     'fallbacks' => [['provider' => 'openrouter', 'model' => 'anthropic/claude-sonnet-5.5']],
        // ],
        //
        // Muse Ember straight from Meta (META_API_KEY), with OpenRouter as the fallback:
        //
        // 'fast' => [
        //     'label' => 'Fast',
        //     'provider' => 'meta',
        //     'model' => 'muse-ember-1.1',
        //     'fallbacks' => [
        //         ['provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free'],
        //         ['provider' => 'openrouter', 'model' => 'anthropic/claude-haiku-5.5'],
        //     ],
        // ],
    ],

    // Seconds to wait for a provider before failing over.
    'timeout' => (int) env('AI_ASSISTANT_TIMEOUT', 90),

    // Tool calls in one reply, at most.
    'max_steps' => (int) env('AI_ASSISTANT_MAX_STEPS', 12),

    /*
     * The assistant's tools are the Sunrice MCP server's own (every tool the
     * installed plugins register, with their instructions), plus its theme
     * template and stylesheet tools. Tools that delete are never offered.
     * Each also needs the admin's own permission for what it does.
     */
    'tools' => [
        // MCP tools the assistant doesn't get, by name.
        'except' => ['run_command', 'read_error_log'],

        /*
         * The area each changing tool belongs to: the admin needs the area's
         * assistant permission (ai-assistant.edit.{area}). Names, or a prefix
         * ending in "*". Exact names win over prefixes. Entry tools
         * (cms_save_entry …) count as "products" for product entries.
         * Changing tools listed nowhere are "other".
         */
        'areas' => [
            'products' => ['commerce_adjust_stock'],
            'orders' => ['commerce_update_order', 'commerce_create_order', 'commerce_refund_order', 'commerce_review_payment_confirmation'],
            'promotions' => ['commerce_save_voucher', 'commerce_save_flash_sale', 'commerce_save_pricing_rule'],
            'layout' => ['cms_save_menu', 'cms_write_template', 'write_template', 'write_stylesheet'],
            'settings' => ['update_settings', 'commerce_update_store_settings', 'commerce_set_store_feature'],
            'content' => ['cms_*', 'upload_media', 'update_media', 'manage_media'],
            'other' => ['save_record', 'run_action', 'cms_save_blueprint'],
        ],

        // Changes that can't be taken back (money recorded, emails sent): their card has no Undo.
        'irreversible' => ['commerce_refund_order', 'commerce_review_payment_confirmation', 'commerce_create_order', 'commerce_update_order', 'upload_media'],

        // Minutes an admin's "Confirm" on a confirmation card stays valid.
        'confirm_minutes' => 30,
    ],

    // What a change card leaves out: columns that change with every save.
    'journal' => [
        'hidden' => ['created_at', 'updated_at', 'search_text', 'version', 'main_version', 'live_version', 'live_updated_at', 'remember_token', 'password'],
    ],

    'limits' => [
        // Output tokens per reply.
        'max_tokens_per_reply' => (int) env('AI_ASSISTANT_MAX_TOKENS', 4000),
        // Requests per admin per minute.
        'per_minute' => (int) env('AI_ASSISTANT_PER_MINUTE', 10),
        // Per admin per day (null for no cap): tokens in + out, and estimated cost in USD.
        'user_daily_tokens' => env('AI_ASSISTANT_USER_DAILY_TOKENS', 300000),
        'user_daily_cost' => env('AI_ASSISTANT_USER_DAILY_COST', 2.00),
        // The whole store per calendar month.
        'monthly_tokens' => env('AI_ASSISTANT_MONTHLY_TOKENS', 10000000),
        'monthly_cost' => env('AI_ASSISTANT_MONTHLY_COST', 50.00),
        // Largest attachment in KB, and the types accepted.
        'attachment_kb' => 4096,
        'attachment_types' => ['image/png', 'image/jpeg', 'image/webp', 'image/gif'],
    ],

    /*
     * USD per million tokens, to estimate cost: model => [input, output].
     * "*" is used for models not listed. Check your provider's prices.
     */
    'pricing' => [
        'anthropic/claude-sonnet-5.5' => [2.00, 10.00],
        'anthropic/claude-haiku-5.5' => [0.10, 0.50],
        'openai/gpt-6.2-sol' => [2.00, 10.00],
        'google/gemini-4-hydrogen' => [1.50, 7.50],
        'meta/muse-ember-1.1:free' => [0.00, 0.00],
        '*' => [4.00, 20.00],
    ],

    'guard' => [
        // A short, cheap check of each message before the assistant answers it: is it about running the store?
        'topic_check' => (bool) env('AI_ASSISTANT_TOPIC_CHECK', true),
        // The model for that check (null: the default model). A small one is enough.
        'topic_model' => ['provider' => env('AI_ASSISTANT_TOPIC_PROVIDER', 'openrouter'), 'model' => env('AI_ASSISTANT_TOPIC_MODEL', 'anthropic/claude-haiku-5.5')],
    ],

    'templates' => [
        // Folders the assistant may write Blade templates in. Nothing outside them, and only *.blade.php.
        'roots' => [
            'resources/views/cms',
            'resources/views/commerce',
            'resources/views/vendor',
            'resources/views/components',
            'resources/views/layouts',
            'resources/views/partials',
        ],
        // Never, even inside a root.
        'deny' => ['resources/views/vendor/sunrice-admin', 'resources/views/vendor/mail'],
        // View namespaces whose templates it may read (to copy them as an override).
        'readable_namespaces' => ['commerce', 'sunrice-cms', 'starter', 'furnishop', 'kain', 'sela', 'account', 'sunrice-account'],
        // After a write, these pages are loaded; one answering 500 puts the old template back.
        'check_paths' => ['/'],
        'max_kb' => 256,
    ],

    'styles' => [
        // Stylesheets the assistant may edit, relative to the app. Only *.css, only these folders.
        'roots' => ['public/commerce-theme', 'public/themes', 'public/css/custom'],
        'max_kb' => 512,
    ],

    'log' => [
        // Days to keep the request log (ai-assistant:prune, daily). null keeps it for ever.
        'keep_days' => (int) env('AI_ASSISTANT_LOG_DAYS', 90),
        // Characters of prompt and reply kept per request.
        'max_chars' => 20000,
    ],
];
