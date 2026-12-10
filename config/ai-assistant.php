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
     * skipped (except ollama).
     */
    'providers' => [
        'openrouter' => [
            'driver' => 'openrouter',
            'key' => env('OPENROUTER_API_KEY'),
            'url' => env('OPENROUTER_URL', 'https://openrouter.ai/api/v1'),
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

    /*
     * The model used unless the admin picks another in the model picker:
     * AI_ASSISTANT_PROVIDER (a name from "providers") and AI_ASSISTANT_MODEL
     * (that provider's model id, e.g. meta/muse-ember-1.1:free on OpenRouter).
     */
    'default' => [
        'provider' => env('AI_ASSISTANT_PROVIDER', 'openrouter'),
        'model' => env('AI_ASSISTANT_MODEL', 'anthropic/claude-sonnet-5.5'),
    ],

    /*
     * Tried in order when the chosen model's provider is down, rate limited
     * or out of credit. AI_ASSISTANT_FALLBACKS is a comma-separated list of
     * provider:model (split at the first colon, so "openrouter:x/y:free"
     * works); a model without "provider:" uses the default provider. Empty
     * means no fallbacks.
     */
    'fallbacks' => array_values(array_filter(array_map(
        fn (string $item): ?array => ($item = trim($item)) === '' ? null
            : (str_contains($item, ':') && ! str_contains(explode(':', $item, 2)[0], '/')
                ? ['provider' => explode(':', $item, 2)[0], 'model' => explode(':', $item, 2)[1]]
                : ['provider' => env('AI_ASSISTANT_PROVIDER', 'openrouter'), 'model' => $item]),
        explode(',', (string) env('AI_ASSISTANT_FALLBACKS', 'openrouter:openai/gpt-6.2-sol,openrouter:google/gemini-4-hydrogen')),
    ))),

    // What the model picker offers (the default is always offered). label => [provider, model].
    'models' => [
        'Claude Sonnet 5.5' => ['provider' => 'openrouter', 'model' => 'anthropic/claude-sonnet-5.5'],
        'Muse Ember 1.1 (free)' => ['provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free'],
        'Claude Haiku 5.5' => ['provider' => 'openrouter', 'model' => 'anthropic/claude-haiku-5.5'],
        'GPT-6.2 Sol' => ['provider' => 'openrouter', 'model' => 'openai/gpt-6.2-sol'],
        'Gemini 4 Hydrogen' => ['provider' => 'openrouter', 'model' => 'google/gemini-4-hydrogen'],
    ],

    // Seconds to wait for a provider before failing over.
    'timeout' => (int) env('AI_ASSISTANT_TIMEOUT', 90),

    // Tool calls in one reply, at most.
    'max_steps' => (int) env('AI_ASSISTANT_MAX_STEPS', 12),

    /*
     * The tools the assistant may use. Each also needs the admin's own
     * permission (see README). Remove a line to switch a tool off.
     */
    'tools' => [
        // Reading
        'store_overview', 'sales_summary', 'low_stock', 'find_orders', 'get_order', 'search_products', 'get_product',
        'list_content', 'get_content', 'get_store_settings', 'get_menu', 'list_templates', 'read_template', 'read_stylesheet',
        // Changing (each change can be undone)
        'update_product', 'update_content', 'save_menu', 'update_store_settings', 'write_template', 'write_stylesheet',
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
        'topic_model' => ['provider' => env('AI_ASSISTANT_PROVIDER', 'openrouter'), 'model' => env('AI_ASSISTANT_TOPIC_MODEL', 'anthropic/claude-haiku-5.5')],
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
