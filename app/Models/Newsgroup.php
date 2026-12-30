<?php
namespace App\Models;
use App\Models\Concerns\HasBackfill;
use App\Support\BackfillPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Newsgroup extends Model
{
    use HasBackfill;

    protected $fillable = ['name', 'active', 'last_article', 'backfill_days', 'backfill_ranges', 'backfill_claims', 'keep_obfuscated', 'removed'];
    protected $casts = ['active' => 'boolean', 'keep_obfuscated' => 'boolean', 'removed' => 'boolean', 'backfill_days' => 'integer', 'backfill_ranges' => 'array', 'backfill_claims' => 'array'];

    /** Backfill-Tage dieser Gruppe (eigener Wert oder der allgemeine) */
    public function backfillDays(): int
    {
        return $this->backfill_days ?? (int) config('indexer.backfill_days');
    }

    /** Rückstand unter Zeilensperre lesen und schreiben: mehrere Crawler-Prozesse teilen sich eine Gruppe. */
    protected function backfillStep(callable $fn): mixed
    {
        return DB::transaction(function () use ($fn) {
            $row = DB::table('newsgroups')->where('id', $this->id)->lockForUpdate()->first(['last_article', 'backfill_ranges', 'backfill_claims']);
            if (!$row) {
                return null;
            }
            $json = fn ($v) => is_string($v) ? json_decode($v, true) : null;
            $out = $fn(BackfillPlan::clean($json($row->backfill_ranges)), BackfillPlan::claims($json($row->backfill_claims)), (int) $row->last_article);
            if (count($out) > 1) {
                $set = ['backfill_ranges' => $out[1] ? json_encode($out[1]) : null, 'backfill_claims' => $out[2] ? json_encode($out[2]) : null] + ($out[3] ?? []);
                DB::table('newsgroups')->where('id', $this->id)->update($set + ['updated_at' => now()]);
                // Stand im Speicher nachziehen, ohne dass ein späteres update() ihn noch einmal schreibt
                $this->setRawAttributes(array_merge($this->getAttributes(), $set));
                $this->syncOriginal();
            }
            return $out[0];
        });
    }

    public function releases() { return $this->hasMany(Release::class); }
}
