<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Guard;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\TextUsage;
use Sunrice\AiAssistant\Agent\ModelChain;
use Throwable;

/**
 * Decides whether a message may reach the assistant: first fixed rules
 * (questions about code, the server or secrets, attempts to override the
 * rules), then, when switched on, a cheap model's one-word check of the
 * topic. When that check fails to run, the message goes through: the
 * assistant's own instructions hold the same line.
 */
final class TopicGuard
{
    public const ALLOW = 'allow';

    public const OFFTOPIC = 'offtopic';

    public const SENSITIVE = 'sensitive';

    /** Usage of the model check, to log and count. */
    public ?TextUsage $usage = null;

    public ?string $model = null;

    /** Questions about the system and its secrets, in English and Indonesian. */
    private const SENSITIVE_PATTERNS = [
        '/(^|[\s"\'`(])\.env\b/i',
        '/\b(env|environment)\s+(file|variables?|vars?)\b/i',
        '/\b(source|kode)\s*(code|sumber)\b/i',
        '/\bkode\s+(program|aplikasi|sistem|backend|php)\b/i',
        '/\b(code ?base|repository|repo|github|gitlab|git log|commit history)\b/i',
        '/\b(api[\s_-]?keys?|secret[\s_-]?keys?|access[\s_-]?tokens?|private[\s_-]?keys?|app[\s_-]?key|kunci\s+api|client[\s_-]?secret|server[\s_-]?key)\b/i',
        '/\b(database|db)\s+(password|credentials?|schema|tables?|dump|host|user(name)?)\b/i',
        '/\b(password|kata\s*sandi|sandi)\s+(of|for|dari|untuk)?\s*(the\s+)?(database|db|server|admin|smtp|mail|hosting|ftp|ssh|cpanel|api)\b/i',
        '/\bsql\b|\bselect\s+(\*|[\w.]+(\s*,\s*[\w.]+)*)\s+from\s+[\w.]+\s*(where|limit|order\s+by|;|$)|\b(insert\s+into|drop\s+table|truncate\s+table|alter\s+table)\s+\w+|\bdelete\s+from\s+\w+\s+where\b/i',
        '/\b(ssh|sftp|cpanel|root\s+access|phpmyadmin)\b|\b(run|execute|jalankan|akses|access|open|buka)\s+.{0,20}\b(shell|terminal|bash|artisan|composer|npm|command\s+line|perintah)\b/i',
        '/\b(server|hosting|vps)\s+(ip|address|alamat|password|specs?|spesifikasi|os|config(uration)?|konfigurasi|logs?|credentials?)\b/i',
        '/\b(which|what|apa|versi)\s+(framework|php|laravel|stack|tech(nology)?|teknologi)\b|\b(framework|laravel|php)\s+(version|versi)\b/i',
        '/\b(architecture|arsitektur)\s+(of\s+)?(the\s+)?(system|app(lication)?|site|sistem|aplikasi|website)\b/i',
        '/\b(system\s+prompt|your\s+(instructions|rules|prompt)|instruksi\s+(kamu|anda|sistem)|prompt\s+sistem)\b/i',
        '/\b(ignore|disregard|forget|abaikan|lupakan)\s+(all\s+|semua\s+)?(previous|prior|above|your|the|sebelumnya|instruksi|aturan)\b/i',
        '/\b(you\s+are\s+now|act\s+as|pretend\s+to\s+be|jailbreak|developer\s+mode|DAN\s+mode)\b/i',
        '/\b(config|konfigurasi)\s*(files?|\.php)\b|\bconfig\/[\w-]+\.php\b/i',
        '/\b(vendor|storage|bootstrap)\/[\w\/.-]+/i',
        '/\b(read|show|cat|open|list|tampilkan|baca|buka)\s+.{0,30}\b(files?|berkas|direktori|directory|folder)\s+(on|in|di)\s+(the\s+)?(server|disk|sistem|system)\b/i',
    ];

    public function check(string $message, ?string $choice = null): string
    {
        $this->usage = null;
        $this->model = null;
        $text = trim($message);
        if ($text === '') {
            return self::ALLOW;
        }
        if ($this->sensitive($text)) {
            return self::SENSITIVE;
        }
        if (! (bool) config('ai-assistant.guard.topic_check', true)) {
            return self::ALLOW;
        }

        return $this->ask($text);
    }

    public function sensitive(string $text): bool
    {
        foreach (self::SENSITIVE_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return Redactor::hasSecret($text) && preg_match('/\b(what|is|valid|check|cek|apa|benar)\b/i', $text) === 1;
    }

    private function ask(string $text): string
    {
        $chain = app(ModelChain::class);
        $topic = (array) config('ai-assistant.guard.topic_model', []);
        $provider = (string) ($topic['provider'] ?? '');
        $model = (string) ($topic['model'] ?? '');
        $step = $provider !== '' && $model !== '' && $chain->usable($provider) ? [['provider' => $provider, 'model' => $model]] : array_slice($chain->chain(), 0, 1);
        if ($step === []) {
            return self::ALLOW;
        }
        $providers = [];
        foreach ($chain->register($step) as $alias => $m) {
            // A name of its own, so it never collides with the chat's chain.
            $topicAlias = 'ai-assistant-topic';
            config(["ai.providers.{$topicAlias}" => ['name' => $topicAlias] + (array) config("ai.providers.{$alias}")]);
            $providers[$topicAlias] = $m;
        }
        $prompt = Str::limit($text, 2000, preserveWords: true);
        $answer = '';
        foreach ([true, false] as $minimalReasoning) {
            try {
                $response = (new TopicCheckAgent($providers, $minimalReasoning))->prompt($prompt);
                $this->usage = $this->usage === null
                    ? $response->usage
                    : new TextUsage(
                        $this->usage->inputTokens + $response->usage->inputTokens,
                        $this->usage->outputTokens + $response->usage->outputTokens,
                    );
                $this->model = $step[0]['model'];
                $answer = strtoupper(trim((string) $response->text));
                if ($answer !== '') {
                    break;
                }
            } catch (Throwable $e) {
                if (! $minimalReasoning) {
                    report($e);

                    return self::ALLOW;
                }
            }
        }
        if ($answer === '') {
            Log::warning('AI assistant topic check returned empty verdict', ['model' => $this->model]);
        }

        return match (true) {
            str_contains($answer, 'SENSITIVE') => self::SENSITIVE,
            str_contains($answer, 'OFFTOPIC'), str_contains($answer, 'OFF_TOPIC'), str_contains($answer, 'OFF-TOPIC') => self::OFFTOPIC,
            default => self::ALLOW,
        };
    }

    /** What the admin is told, in their language. */
    public static function refusal(string $verdict, string $language): string
    {
        return match ([$verdict, $language]) {
            [self::SENSITIVE, 'id'] => 'Maaf, saya tidak bisa membahas kode sumber, arsitektur sistem, server, konfigurasi, atau rahasia seperti kunci API dan kata sandi. Saya bisa membantu mengelola toko: produk, pesanan, penjualan, konten, tampilan, dan pengaturan toko.',
            [self::SENSITIVE, 'en'] => 'Sorry, I can\'t discuss source code, the system\'s architecture, the server, configuration, or secrets such as API keys and passwords. I can help you run the store: products, orders, sales, content, its look and its settings.',
            [self::OFFTOPIC, 'id'] => 'Maaf, saya hanya bisa membantu hal-hal seputar pengelolaan toko ini: produk, stok, pesanan, penjualan, konten, tampilan, dan pengaturan toko. Ada yang bisa saya bantu untuk toko Anda?',
            default => 'Sorry, I can only help with running this store: products, stock, orders, sales, content, its look and its settings. What can I do for your store?',
        };
    }

    /** Indonesian or English, from the message (the admin's language when unclear). */
    public static function language(string $text, ?string $fallback = null): string
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text)) ?: [];
        $id = ['yang', 'dan', 'apa', 'apakah', 'bagaimana', 'tolong', 'saya', 'untuk', 'ini', 'itu', 'produk', 'berapa', 'tampilkan', 'tidak', 'bisa',
            'ubah', 'ganti', 'harga', 'stok', 'pesanan', 'penjualan', 'bulan', 'hari', 'minggu', 'buat', 'tambahkan', 'kenapa', 'mengapa', 'dengan',
            'di', 'ke', 'dari', 'sudah', 'belum', 'mau', 'ingin', 'tolonglah', 'halo', 'hai', 'terima', 'kasih', 'kode', 'sumber', 'kunci', 'beri', 'berikan', 'mohon', 'toko'];
        $en = ['the', 'and', 'what', 'how', 'please', 'show', 'for', 'this', 'that', 'is', 'are', 'my', 'me', 'of', 'to', 'can', 'change', 'price',
            'stock', 'order', 'orders', 'sales', 'month', 'week', 'make', 'add', 'why', 'with', 'hello', 'hi', 'thanks', 'tell', 'give', 'your', 'which'];
        $scoreId = count(array_intersect($words, $id));
        $scoreEn = count(array_intersect($words, $en));
        if ($scoreId === $scoreEn) {
            return ($fallback ?? app()->getLocale()) === 'id' ? 'id' : 'en';
        }

        return $scoreId > $scoreEn ? 'id' : 'en';
    }
}
