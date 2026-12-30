<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Sunrice\Admin\Ai\Tools\GetSettings;
use Sunrice\Admin\Media\Media;
use Sunrice\Admin\Panel;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Models\Entry;
use Throwable;

/**
 * The Confirm card's one line, in plain words: what will happen and to
 * what ("Move to trash: page “About us”", "Restore from trash: page “About
 * us”", "Publish: product “Sofa Oslo”", "Cancel order #1042"). Never a
 * tool name: a tool without its own label reads "Confirm this change".
 */
final class ConfirmLabel
{
    /**
     * What Commerce says it will do ("This will {sentence}. Ask the user
     * first, …"), always in English: the title in Indonesian, with what
     * the sentence names, and what the card's button says.
     *
     * @var array<string, array{0: string, 1: string, 2: string}> pattern => [title, button in English, button in Indonesian]
     */
    private const COMMERCE = [
        '/^record a refund of (.+) on order (.+)$/' => ['Catat pengembalian dana $1 untuk pesanan $2', 'Record refund', 'Catat pengembalian dana'],
        '/^cancel order (.+)$/' => ['Batalkan pesanan $1', 'Cancel order', 'Batalkan pesanan'],
        '/^mark order (.+) as paid$/' => ['Tandai pesanan $1 lunas', 'Mark as paid', 'Tandai lunas'],
        '/^approve the payment for order (.+)$/' => ['Setujui pembayaran pesanan $1', 'Approve payment', 'Setujui pembayaran'],
        '/^reject the payment for order (.+)$/' => ['Tolak pembayaran pesanan $1', 'Reject payment', 'Tolak pembayaran'],
        '/^switch on "(.+)"$/' => ['Aktifkan “$1”', 'Switch on', 'Aktifkan'],
        '/^switch off "(.+)"$/' => ['Matikan “$1”', 'Switch off', 'Matikan'],
        '/^save an active pricing rule that changes prices of every product$/' => ['Simpan aturan harga aktif yang mengubah harga semua produk', 'Save pricing rule', 'Simpan aturan harga'],
        '/^save an active pricing rule that changes prices of the chosen .+$/' => ['Simpan aturan harga aktif yang mengubah harga produk pilihan', 'Save pricing rule', 'Simpan aturan harga'],
        '/^save an active flash sale that changes the prices of (\d+) item\(s\)$/' => ['Simpan flash sale aktif yang mengubah harga $1 produk', 'Save flash sale', 'Simpan flash sale'],
    ];

    /** @param  array<string, mixed>  $arguments */
    public function for(string $tool, array $arguments, ?string $error = null, string $language = 'en', ?string $kind = null): string
    {
        $id = $language === 'id';
        $trash = $id ? 'Pindahkan ke tempat sampah' : 'Move to trash';

        $label = match ($kind) {
            'restore' => $this->restoring($tool, $arguments, $id),
            'publish' => $this->publishing($tool, $arguments, $id),
            'code' => $this->trashing($id ? 'Pasang kode di situs' : 'Put code on the site', ['', $this->section($arguments['section'] ?? null) ?? (is_string($arguments['path'] ?? null) ? $arguments['path'] : null)], ''),
            default => null,
        } ?? match ($tool) {
            'cms_trash_entry' => $this->trashing($trash, $this->entry($arguments['id'] ?? null), $id ? 'entri' : 'entry'),
            'manage_media' => $this->trashing($trash, $this->media($arguments['id'] ?? null), 'file'),
            'delete_record' => $this->trashing($trash, $this->record($arguments['resource'] ?? null, $arguments['id'] ?? null), $id ? 'data' : 'record'),
            default => $this->fromError($error, $id),
        };

        return $label ?? ($id ? 'Konfirmasi perubahan ini' : 'Confirm this change');
    }

    /**
     * The card's button, which says what it does ("Move to trash",
     * "Record refund"), and whether that is into the trash. "Confirm" when
     * the tool doesn't say what it will do.
     *
     * @return array{action: string, trash?: true}
     */
    public function button(?string $error = null, string $language = 'en', ?string $kind = null): array
    {
        $id = $language === 'id';
        if ($kind !== null) {
            return match ($kind) {
                'trash' => ['action' => $id ? 'Pindahkan ke tempat sampah' : 'Move to trash', 'trash' => true],
                'restore' => ['action' => $id ? 'Pulihkan' : 'Restore'],
                'publish' => ['action' => $id ? 'Terbitkan' : 'Publish'],
                default => ['action' => $id ? 'Pasang di situs' : 'Put on the site'],
            };
        }
        $sentence = (string) self::sentence($error);
        foreach (self::COMMERCE as $pattern => [, $english, $indonesian]) {
            if (preg_match($pattern, $sentence) === 1) {
                return ['action' => $id ? $indonesian : $english];
            }
        }

        return ['action' => $id ? 'Konfirmasi' : 'Confirm'];
    }

    /**
     * The change card's title once it has happened, in the same words as
     * the Confirm card but past tense: "Moved to trash: page “About us”",
     * "Restored from trash: …", "Published: …", "Unpublished: …",
     * "Updated: …", "Restored backup: “…”". A tool it doesn't know reads
     * "Changed: <what it touched>", never the tool name.
     *
     * @param  array<string, mixed>  $arguments
     * @param  string  $names  what the change touched (activity labels), when the call itself doesn't say
     */
    public function done(string $tool, array $arguments, ?string $kind, string $language = 'en', string $names = ''): string
    {
        $id = $language === 'id';
        $action = is_string($arguments['action'] ?? null) ? strtolower($arguments['action']) : '';
        $verb = match (true) {
            $kind === 'restore' && $tool === 'code_backups' => $id ? 'Cadangan dipulihkan' : 'Restored backup',
            $kind === 'restore' => $id ? 'Dipulihkan dari tempat sampah' : 'Restored from trash',
            $kind === 'trash' => $id ? 'Dipindahkan ke tempat sampah' : 'Moved to trash',
            $kind === 'publish' => $id ? 'Diterbitkan' : 'Published',
            preg_match('/unpublish/', strtolower($tool).' '.$action) === 1 => $id ? 'Batal terbit' : 'Unpublished',
            preg_match('/(^|_)(save|update|edit|set|write|rename|reorder)(_|$)/', $tool) === 1 => $id ? 'Diperbarui' : 'Updated',
            default => $id ? 'Diubah' : 'Changed',
        };

        if ($tool === 'code_backups') {
            $what = ['', is_string($arguments['id'] ?? null) ? $arguments['id'] : null];
        } else {
            $what = $this->what($tool, $arguments);
            $title = $arguments['title'] ?? null;
            if (($what === null || $what[1] === null || $what[1] === '') && is_string($title) && $title !== '') {
                $what = [$what[0] ?? $this->collection($arguments['collection'] ?? null) ?? '', $title];
            }
        }
        if (($what === null || $what[1] === null || $what[1] === '') && $names !== '') {
            $what = [$what[0] ?? '', $names];
        }

        return $this->trashing($verb, $what, '');
    }

    /**
     * "Restore from trash: page “About us”" ("Restore backup: “…”" for code backups).
     *
     * @param  array<string, mixed>  $arguments
     */
    private function restoring(string $tool, array $arguments, bool $id): string
    {
        if ($tool === 'code_backups') {
            return $this->trashing($id ? 'Pulihkan cadangan' : 'Restore backup', ['', is_string($arguments['id'] ?? null) ? $arguments['id'] : null], '');
        }

        return $this->trashing($id ? 'Pulihkan dari tempat sampah' : 'Restore from trash', $this->what($tool, $arguments), $id ? 'data' : 'item');
    }

    /**
     * "Publish: product “Sofa Oslo”".
     *
     * @param  array<string, mixed>  $arguments
     */
    private function publishing(string $tool, array $arguments, bool $id): string
    {
        $what = $this->what($tool, $arguments);
        $title = $arguments['title'] ?? null;
        if (($what === null || $what[1] === null || $what[1] === '') && is_string($title) && $title !== '') {
            // A new entry (cms_save_entry with "collection", no "id"): its title is in the call.
            $what = [$what[0] ?? $this->collection($arguments['collection'] ?? null) ?? ($id ? 'entri' : 'entry'), $title];
        }

        return $this->trashing($id ? 'Terbitkan' : 'Publish', $what, $id ? 'entri' : 'entry');
    }

    /**
     * What a call is about: an entry, a media file, a record.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{0: string, 1: ?string}|null
     */
    private function what(string $tool, array $arguments): ?array
    {
        $ids = $arguments['ids'] ?? null;

        return match (true) {
            $tool === 'manage_media' => $this->media($arguments['id'] ?? null),
            $tool === 'run_action' => $this->record($arguments['resource'] ?? null, is_array($ids) && count($ids) === 1 ? reset($ids) : null),
            in_array($tool, ['delete_record', 'save_record'], true) => $this->record($arguments['resource'] ?? null, $arguments['id'] ?? null),
            $tool === 'commerce_update_product' => $this->entry($arguments['product'] ?? null) ?? ['product', is_string($arguments['product'] ?? null) ? $arguments['product'] : null],
            default => $this->entry($arguments['id'] ?? $arguments['entry'] ?? null),
        };
    }

    /** A collection's kind ("page", "product") by its handle. */
    private function collection(mixed $handle): ?string
    {
        if (! is_string($handle) || ! class_exists(Collection::class)) {
            return null;
        }
        try {
            $title = (string) Collection::query()->where('handle', $handle)->value('title');

            return $title !== '' ? Str::lower(Str::singular($title)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function section(mixed $key): ?string
    {
        return GetSettings::section($key)?->label();
    }

    /** @param  array{0: string, 1: ?string}|null  $what  [kind, name] */
    private function trashing(string $verb, ?array $what, string $fallbackKind): string
    {
        [$kind, $name] = $what ?? [$fallbackKind, null];

        return $verb.':'.($kind !== '' ? ' '.$kind : '').($name !== null && $name !== '' ? ' “'.Str::limit($name, 80).'”' : '');
    }

    /**
     * Commerce asks in a sentence: "This will cancel order #1042. Ask the user first, …" → "Cancel order #1042".
     */
    private function fromError(?string $error, bool $id): ?string
    {
        $sentence = self::sentence($error);
        if ($sentence === null) {
            return null;
        }
        foreach ($id ? self::COMMERCE : [] as $pattern => [$title]) {
            if (preg_match($pattern, $sentence) === 1) {
                return Str::limit((string) preg_replace($pattern, $title, $sentence), 120);
            }
        }

        return Str::ucfirst(Str::limit($sentence, 120));
    }

    private static function sentence(?string $error): ?string
    {
        return $error !== null && preg_match('/This will (.+?)\.\s*Ask the user/s', $error, $m) === 1 ? trim($m[1]) : null;
    }

    /** @return array{0: string, 1: ?string}|null */
    private function entry(mixed $id): ?array
    {
        if ((! is_int($id) && ! (is_string($id) && ctype_digit($id))) || ! class_exists(Entry::class)) {
            return null;
        }
        try {
            $entry = Entry::query()->withTrashed()->with('collection', 'translations')->find((int) $id);
            if ($entry === null) {
                return null;
            }
            $collection = (string) $entry->collection->title;
            $kind = $collection !== '' ? Str::lower(Str::singular($collection)) : 'entry';

            $translation = $entry->mainTranslation();

            // A draft that was never published has only its draft title.
            return [$kind, $translation === null ? null : ($translation->draft_title ?: $translation->title)];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0: string, 1: ?string}|null */
    private function media(mixed $id): ?array
    {
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return null;
        }
        try {
            $file = Media::query()->withTrashed()->find((int) $id);

            return $file === null ? null : ['file', (string) ($file->title ?: $file->filename)];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0: string, 1: ?string}|null */
    private function record(mixed $resource, mixed $id): ?array
    {
        if (! is_string($resource) || (! is_int($id) && ! is_string($id))) {
            return null;
        }
        try {
            $registered = app(Panel::class)->getResources()[$resource] ?? null;
            if ($registered === null) {
                return null;
            }
            $class = $registered->class;
            $query = $class::query();
            // A record in the trash (one to restore) still has its name.
            $record = (in_array(SoftDeletes::class, class_uses_recursive($class), true) ? $query->withoutGlobalScope(SoftDeletingScope::class) : $query)->whereKey($id)->first();

            return [Str::lower($class::singularLabel()), $record === null ? null : $class::title($record)];
        } catch (Throwable) {
            return null;
        }
    }
}
