<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Release extends Model
{
    protected $guarded = [];
    protected $hidden = ['nzb_password'];
    protected $casts = [
        'files' => \App\Casts\ReleaseFiles::class, 'posted_at' => 'datetime', 'nzb_date' => 'datetime',
        'obfuscated' => 'boolean', 'real_exact' => 'boolean', 'inspected' => 'boolean', 'locked' => 'boolean', 'meta_checked' => 'boolean',
    ];

    /** Pre-Daten immer mitladen (eine Abfrage pro Liste) */
    protected $with = ['pre'];

    protected static function booted(): void
    {
        // Neuer oder aufgelöster Name: passendes Pre suchen
        static::saving(function (Release $r) {
            if ($r->isDirty('name') && $r->name) {
                $r->pre_id = Predb::where('title', $r->name)->value('id');
            }
        });
        static::saved(fn (Release $r) => \App\Services\Search\ReleaseIndex::sync($r));
        static::deleted(fn (Release $r) => \App\Services\Search\ReleaseIndex::remove([$r->id]));
    }

    public function newsgroup() { return $this->belongsTo(Newsgroup::class); }
    public function media() { return $this->belongsTo(Media::class); }
    public function pre() { return $this->belongsTo(Predb::class, 'pre_id'); }

    /** Aus einer NZB eingelesen (Uploader, Admin), nicht vom Crawler gefunden */
    public function isImported(): bool
    {
        return $this->nzb_date !== null;
    }

    /** Nur Releases, die User sehen dürfen: komplett, kein Spam, nicht passwortgeschützt, Name bekannt. */
    /**
     * Lohnt sich die Suche nach dem echten Namen? Kein Spam, und verschleierte erst ab der Größe, unter der das
     * Aufräumen sie ohnehin nach Stunden löscht. Sonst belegen Hunderttausende Einzeldateien alle Plätze.
     */
    public function scopeWorthNaming($q)
    {
        $min = max(0, (int) config('indexer.delete_obfuscated_small_mb')) * 1048576;
        $max = self::maxObfuscatedBytes();
        return $q->where('status', '!=', 'spam')
            ->where(fn ($w) => $w->where('obfuscated', false)->orWhere(fn ($o) => $o
                ->when($min > 0, fn ($x) => $x->where('size', '>=', $min))
                ->when($max > 0, fn ($x) => $x->where('size', '<', $max))));
    }

    /** Ab dieser Größe ist ein verschleiertes "Release" ein Gemisch vieler Uploads (0 = keine Grenze) */
    public static function maxObfuscatedBytes(): int
    {
        return max(0, (int) config('indexer.max_obfuscated_gb')) * 1073741824;
    }

    public function scopeVisible($q)
    {
        return $q->where('completion', '>=', config('indexer.min_completion'))
            ->where('status', 'ok')
            ->where('obfuscated', false);
    }

    /**
     * Alle Spalten außer "files" (Artikel-Liste, bei großen Releases mehrere MB). Für Listen und Suche,
     * die nur anzeigen. Gespeichert werden kann so ein Release trotzdem (nur geänderte Felder).
     */
    public function scopeLite($q)
    {
        static $cols = null;
        $cols ??= array_values(array_diff(\Illuminate\Support\Facades\Schema::getColumnListing($this->getTable()), ['files']));
        return $q->select(array_map(fn ($c) => $this->getTable() . '.' . $c, $cols));
    }

    public function scopeCategory($q, array $ids)
    {
        return $ids ? $q->whereIn('category_id', $ids) : $q;
    }

    public function scopeSearch($q, ?string $term)
    {
        // Höchstens 16 Wörter wie bei Manticore: sonst legt eine endlose Suche die Datenbank lahm
        foreach (array_slice(preg_split('/[\s.]+/', trim(mb_substr((string) $term, 0, 500)), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 16) as $w) {
            $q->where('name', 'like', '%' . addcslashes($w, '%_') . '%');
        }
        return $q;
    }
}
