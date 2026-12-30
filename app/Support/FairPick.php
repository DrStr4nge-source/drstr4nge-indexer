<?php
namespace App\Support;

use App\Models\Newsgroup;
use Illuminate\Database\Eloquent\Builder;

/** Wählt Releases reihum aus allen Newsgroups, damit eine sehr große Gruppe die anderen nicht verdrängt. */
class FairPick
{
    /**
     * Die neuesten Treffer je Gruppe, abwechselnd aus jeder Gruppe, höchstens $limit.
     * @return list<int>
     */
    public static function ids(Builder $query, int $limit): array
    {
        $lists = [];
        foreach (Newsgroup::orderBy('id')->pluck('id') as $gid) {
            $lists[] = (clone $query)->where('newsgroup_id', $gid)->orderByDesc('id')->limit($limit)->pluck('id')->all();
        }
        return self::interleave($lists, $limit);
    }

    /** @param list<list<int>> $lists */
    public static function interleave(array $lists, int $limit): array
    {
        $out = [];
        for ($i = 0; count($out) < $limit; $i++) {
            $any = false;
            foreach ($lists as $list) {
                if (isset($list[$i])) {
                    $any = true;
                    $out[] = $list[$i];
                    if (count($out) >= $limit) {
                        break;
                    }
                }
            }
            if (!$any) {
                break;
            }
        }
        return $out;
    }
}
