<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Guard;

/**
 * Masks anything that looks like a key, token or password, in what tools
 * give the model, in replies and in the log.
 */
final class Redactor
{
    public const MASK = '[redacted]';

    /** Keys whose values are secrets, in data a tool returns. */
    private const SECRET_KEYS = '/(^|_|-|\b)(pass(word|wd|phrase)?|secret|token|api_?key|server_?key|client_?key|private_?key|access_?key|credential|signature_?key|webhook_?secret|app_?key|dsn)($|_|-|\b)/i';

    /** @var list<string> Patterns of secrets in text; the whole match is masked. */
    private const PATTERNS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s',
        '/\bsk-(?:or-v1-|ant-|proj-|live-|test-)?[A-Za-z0-9_\-]{16,}/',
        '/\b(?:rk|pk|sk)_(?:live|test)_[A-Za-z0-9]{16,}/',
        '/\bAKIA[0-9A-Z]{16}\b/',
        '/\b(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{30,}\b/',
        '/\bgithub_pat_[A-Za-z0-9_]{30,}\b/',
        '/\bxox[abposr]-[A-Za-z0-9-]{10,}/',
        '/\bAIza[0-9A-Za-z_\-]{30,}/',
        '/\bxnd_(?:development|production|public)_[A-Za-z0-9_]{16,}/',
        '/\b(?:SB-)?Mid-(?:server|client)-[A-Za-z0-9_\-]{10,}/',
        '/\bsra?_[A-Za-z0-9]{24,}\b/',
        '/\bbase64:[A-Za-z0-9+\/]{32,}={0,2}/',
        '/\beyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}/',
        '/\bBearer\s+[A-Za-z0-9._~+\/\-]{16,}=*/i',
        '/\b[a-z][a-z0-9+.\-]*:\/\/[^\s:\/@]+:[^\s@\/]+@/i',   // credentials in URLs
    ];

    /** "password: hunter2", "API_KEY=abc…": the label stays, the value goes. */
    private const ASSIGNMENT = '/\b((?:[A-Z0-9]+_)*(?:PASS(?:WORD|WD)?|SECRET|TOKEN|API_?KEY|SERVER_?KEY|CLIENT_?KEY|PRIVATE_?KEY|ACCESS_?KEY|APP_?KEY|CREDENTIALS?)(?:_[A-Z0-9]+)*|password|passwd|secret|token|api[ _-]?key|server[ _-]?key|private[ _-]?key|access[ _-]?key|kata ?sandi)(\s*["\']?\s*[:=]\s*["\']?)(?!\[redacted\])([^\s"\',;<>]{4,})/i';

    /** Whether a field with this name holds a key, password or token. */
    public static function isSecretKey(string $key): bool
    {
        return preg_match(self::SECRET_KEYS, $key) === 1;
    }

    public static function text(string $text): string
    {
        $text = (string) preg_replace(self::PATTERNS, self::MASK, $text);

        return (string) preg_replace(self::ASSIGNMENT, '$1$2'.self::MASK, $text);
    }

    /** Masks secret-looking values and keys' values, at every depth. */
    public static function data(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && preg_match(self::SECRET_KEYS, $key) === 1 && (is_string($value) || is_numeric($value)) && $value !== '') {
            return self::MASK;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::data($v, is_string($k) ? $k : $key);
            }

            return $out;
        }

        return is_string($value) ? self::text($value) : $value;
    }

    /** Whether the text holds something that looks like a secret. */
    public static function hasSecret(string $text): bool
    {
        return self::text($text) !== $text;
    }
}
