<?php

namespace App\Services;

use App\Models\EducationLevel;
use App\Models\Subject;
use App\Models\TaxonomyAlias;
use App\Models\Topic;
use App\Models\VocationalField;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Taksonomi berjenjang & berversi: jenjang → kelas → mapel → topik, plus bidang/program/konsentrasi SMK.
 * Nama/kode lama tetap dikenali melalui alias (MK-TX-05, AT-11).
 */
class Taxonomy
{
    public static function findSubject(int $levelId, string $nameOrCode): ?Subject
    {
        $q = trim($nameOrCode);
        if ($q === '') {
            return null;
        }
        $s = Subject::where('education_level_id', $levelId)->where(fn ($w) => $w->where('name', $q)->orWhere('code', Str::slug($q)))->first();
        if ($s) {
            return $s;
        }
        $alias = TaxonomyAlias::where('target_type', 'subject')->where(fn ($w) => $w->where('alias', $q)->orWhere('alias_code', Str::slug($q)))->get();
        foreach ($alias as $a) {
            $s = Subject::where('id', $a->target_id)->where('education_level_id', $levelId)->first();
            if ($s) {
                return $s;
            }
        }
        return null;
    }

    /** Kode mapel di URL katalog → id mapel (termasuk kode lama melalui alias). */
    public static function subjectIdsByCode(?int $levelId, string $code): array
    {
        $q = Subject::where('code', $code);
        if ($levelId) {
            $q->where('education_level_id', $levelId);
        }
        $ids = $q->pluck('id')->all();
        $aliasIds = TaxonomyAlias::where('target_type', 'subject')->where('alias_code', $code)->pluck('target_id')->all();
        if ($aliasIds && $levelId) {
            $aliasIds = Subject::whereIn('id', $aliasIds)->where('education_level_id', $levelId)->pluck('id')->all();
        }
        return array_values(array_unique(array_merge($ids, $aliasIds)));
    }

    /** Pohon taksonomi lengkap untuk filter & formulir (di-cache). */
    public static function tree(bool $withInactive = false): array
    {
        $build = function () use ($withInactive) {
            $levels = EducationLevel::with(['grades', 'subjects'])->orderBy('sort')->get();
            $aliases = TaxonomyAlias::all()->groupBy(fn ($a) => $a->target_type.':'.$a->target_id);
            $topics = Topic::where('active', true)->orderBy('name')->get()->groupBy('subject_id');
            $voc = VocationalField::orderBy('name')->get();
            $out = [];
            foreach ($levels as $l) {
                if (! $withInactive && ! $l->active) {
                    continue;
                }
                $out[] = [
                    'id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'active' => $l->active, 'description' => $l->description,
                    'grades' => $l->grades->filter(fn ($g) => $withInactive || $g->active)->map(fn ($g) => ['id' => $g->id, 'number' => $g->number, 'name' => $g->name, 'phase' => $g->phase, 'active' => $g->active])->values(),
                    'subjects' => $l->subjects->filter(fn ($s) => $withInactive || $s->active)->map(fn ($s) => [
                        'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'group' => $s->group, 'parent_id' => $s->parent_id,
                        'vocational_field_id' => $s->vocational_field_id, 'grade_from' => $s->grade_from, 'grade_to' => $s->grade_to,
                        'curriculum' => $s->curriculum, 'taxonomy_version' => $s->taxonomy_version, 'active' => $s->active,
                        'aliases' => ($aliases['subject:'.$s->id] ?? collect())->map(fn ($a) => ['id' => $a->id, 'alias' => $a->alias, 'alias_code' => $a->alias_code, 'note' => $a->note])->values(),
                        'topics' => ($topics[$s->id] ?? collect())->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'grade_id' => $t->grade_id])->values(),
                    ])->values(),
                ];
            }
            return [
                'levels' => $out,
                'vocational' => $voc->filter(fn ($v) => $withInactive || $v->active)->map(fn ($v) => ['id' => $v->id, 'parent_id' => $v->parent_id, 'kind' => $v->kind, 'code' => $v->code, 'name' => $v->name, 'years' => $v->years, 'active' => $v->active])->values(),
                'groups' => self::GROUPS,
            ];
        };
        // simpan sebagai array murni (cache Laravel tidak menyimpan objek Collection)
        $plain = fn () => json_decode(json_encode($build()), true);
        return $withInactive ? $plain() : Cache::remember('mk-taxonomy', 600, $plain);
    }

    public static function flush(): void
    {
        Cache::forget('mk-taxonomy');
    }

    public const GROUPS = [
        'umum' => 'Mapel umum', 'agama' => 'Pendidikan agama', 'pilihan' => 'Mapel pilihan', 'muatan_lokal' => 'Muatan lokal',
        'kejuruan_dasar' => 'Dasar program keahlian', 'kejuruan_konsentrasi' => 'Konsentrasi keahlian', 'pkl' => 'Praktik kerja lapangan',
    ];
}
