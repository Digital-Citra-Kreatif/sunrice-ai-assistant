<?php

declare(strict_types=1);

/*
 * Sunrice AI assistant. API keys belong in .env only; nothing here is shown
 * in the admin. See README.md for every key.
 */
return [

    // The kill switch: false hides nothing but refuses every chat request with a clear message, whatever Settings → AI assistant says.
    'enabled' => (bool) env('AI_ASSISTANT_ENABLED', true),

    /*
     * Providers the assistant may use, by a name of your choice. The driver
     * is a laravel/ai driver: openrouter, openai, anthropic, gemini, groq,
     * mistral, deepseek, xai, ollama, or openai-compatible for any server
     * speaking the OpenAI chat API at "url". A provider without a key is
     * skipped (except ollama). Keys belong in .env only. Customers are told
     * which companies get their messages: "company" names one yourself.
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
            'company' => 'Meta',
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
         * Sent with every request (with find_tools). Every tool definition
         * costs input tokens on every step, so the rest wait until
         * find_tools loads their group; then they stay for the conversation.
         */
        'core' => ['commerce_get_store_info', 'commerce_list_products', 'commerce_get_product', 'commerce_update_product', 'cms_list_entries', 'cms_trash_entry'],

        // The groups find_tools loads: name patterns (fnmatch), first match wins. Tools no group claims are in "other".
        'groups' => [
            'products' => ['commerce_*product*', 'commerce_adjust_stock', 'commerce_*voucher*', 'commerce_*flash_sale*', 'commerce_*pricing_rule*'],
            'orders' => ['commerce_*order*', 'commerce_*payment*', 'commerce_*customer*', 'commerce_quote_shipping', 'commerce_sales_report'],
            'design' => ['*template*', '*stylesheet*', 'commerce_get_storefront_guide', 'code_backups', 'cms_render_page'],
            'content' => ['cms_*'],
            'media' => ['*media*', 'request_upload', 'save_attachment'],
            'settings' => ['*settings*', 'commerce_set_store_feature', 'commerce_get_store_info', 'get_panel_info', '*record*', 'run_action', 'get_activity', 'read_docs'],
        ],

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

        // Show raw tool-call cards in the chat (change and confirmation cards always show).
        'show_calls' => (bool) env('AI_ASSISTANT_SHOW_TOOL_CALLS', false),
    ],

    // What a change card leaves out: columns that change with every save, and internal book-keeping records (kept for undo).
    'journal' => [
        'hidden' => ['created_at', 'updated_at', 'search_text', 'version', 'main_version', 'live_version', 'live_updated_at', 'remember_token', 'password'],
        'hidden_models' => ['Sunrice\\Cms\\Models\\Revision'],
        'hidden_tables' => ['sunrice_revisions', 'sunrice_media_usages', 'sunrice_references'],
    ],

    'limits' => [
        // Output tokens per reply.
        'max_tokens_per_reply' => (int) env('AI_ASSISTANT_MAX_TOKENS', 4000),
        // Requests per admin per minute.
        'per_minute' => (int) env('AI_ASSISTANT_PER_MINUTE', 10),
        // Per admin per day (null for no cap): tokens in + out.
        'user_daily_tokens' => env('AI_ASSISTANT_USER_DAILY_TOKENS', 300000),
        // The whole store per calendar month.
        'monthly_tokens' => env('AI_ASSISTANT_MONTHLY_TOKENS', 10000000),
    ],

    // Files attached in the chat. They are kept privately (only the admin who
    // attached one can open it) and sent to the model once, in the turn they
    // arrive; later turns only name them. Office, CSV and text files reach
    // the model as text, never as the file itself.
    'attachments' => [
        // Per message.
        'max_files' => (int) env('AI_ASSISTANT_ATTACH_MAX_FILES', 10),
        'max_total_kb' => (int) env('AI_ASSISTANT_ATTACH_TOTAL_KB', 30720),
        // Per file.
        'max_kb' => (int) env('AI_ASSISTANT_ATTACH_MAX_KB', 10240),
        // Extension => type. Nothing else can be attached.
        'types' => [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
            'md' => 'text/markdown',
            'json' => 'application/json',
        ],
        // Text the model gets from one file at most (KB), and from a spreadsheet: the header and this many rows per sheet.
        'text_kb' => (int) env('AI_ASSISTANT_ATTACH_TEXT_KB', 24),
        'sheet_rows' => (int) env('AI_ASSISTANT_ATTACH_SHEET_ROWS', 30),
        // Models (ids, * wildcards) that take images, and PDFs as files. Others get a PDF's text, and a note for an image.
        'image_models' => ['*'],
        'pdf_models' => ['anthropic/*', 'claude-*', 'google/*', 'gemini-*', 'openai/*', 'gpt-*'],
        // Where the files are kept (a private disk).
        'disk' => env('AI_ASSISTANT_ATTACH_DISK', 'local'),
        'directory' => 'ai-assistant/attachments',
    ],

    'guard' => [
        // A short, cheap check of each message before the assistant answers it: is it about running the store?
        'topic_check' => (bool) env('AI_ASSISTANT_TOPIC_CHECK', true),
        // The model for that check (null: the default model). A small one is enough.
        'topic_model' => ['provider' => env('AI_ASSISTANT_TOPIC_PROVIDER', 'openrouter'), 'model' => env('AI_ASSISTANT_TOPIC_MODEL', 'meta/muse-ember-1.1:free')],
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

    'chats' => [
        // Days to keep a chat after its last message, then ai-assistant:prune (daily) deletes it with its files.
        // null keeps every chat: nothing is deleted unless you choose it.
        'keep_days' => env('AI_ASSISTANT_CHAT_DAYS'),
    ],

    'log' => [
        // Days to keep the request log (ai-assistant:prune, daily). null keeps it for ever.
        'keep_days' => (int) env('AI_ASSISTANT_LOG_DAYS', 90),
        // Characters of prompt and reply kept per request.
        'max_chars' => 20000,
    ],

    // The assistant for customers of a multi-tenant app. Its switch, model, ceiling and retention are under Settings → AI for customers.
    'customers' => [
        // Of the staff's limits none holds for customers: these do. Messages a person can send in a minute.
        'per_minute' => 10,
        // Answers at the same time in the whole app. Each keeps a PHP worker busy, so leave some for the rest.
        // With 1 there is one answer at a time for all customers together: enough to try it, not for real use.
        'at_once' => 5,
        // Of those, the most for one person, and for all workspaces of one owner together.
        // Both stay below at_once, whatever they say, so nobody can take the last place. Only with at_once 1 can they.
        'at_once_per_person' => 2,
        'at_once_per_owner' => 3,
        // Steps of one answer (at most 12), and tokens the model may write in each. A step starts only when the most it can cost is left.
        'max_steps' => 12,
        'max_tokens_per_step' => 2000,
        // Months to keep the numbers of what customers used, without any text. null keeps them.
        'keep_numbers_months' => 24,
        // What customers pay with: credits for 1,000 tokens in and out, by model id (* wildcards, the longest that fits counts).
        'weights' => [
            '*' => ['in' => 1, 'out' => 4],
        ],
        // What it costs you, for staff only: money for 1,000,000 tokens in and out, by model id, and in which currency.
        // Without a price the cost isn't known.
        'currency' => 'USD',
        'prices' => [
            // 'company/model' => ['in' => 1.50, 'out' => 6.00],
        ],
    ],
];
