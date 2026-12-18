<?php

namespace App\Services;

use App\Models\MediaVersion;
use App\Models\Product;
use App\Models\User;

/** Bentuk data JSON untuk frontend. */
class Present
{
    public static function img(?string $path): ?string
    {
        return $path ? '/gambar/'.$path : null;
    }

    public static function user(?User $u): ?array
    {
        if (! $u) {
            return null;
        }
        $u->loadMissing(['school', 'creatorProfile']);
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_label' => $u->roleLabel(), 'phone' => $u->phone,
            'school' => $u->school ? ['id' => $u->school->id, 'name' => $u->school->name, 'jenjang' => $u->school->jenjang, 'npsn' => $u->school->npsn] : null,
            'school_role' => $u->school_role, 'is_school_buyer' => $u->isSchoolBuyer(), 'is_curator' => $u->isCurator(), 'is_admin' => $u->isAdmin(), 'is_creator' => $u->isCreator(),
            'creator_slug' => $u->creatorProfile?->slug, 'studio_token_hint' => $u->studio_token_hint,
        ];
    }

    public static function taxLabel($m): array
    {
        return [
            'level' => $m->level ? ['id' => $m->level->id, 'code' => $m->level->code, 'name' => $m->level->name] : null,
            'grade' => $m->grade ? ['id' => $m->grade->id, 'number' => $m->grade->number, 'name' => $m->grade->name] : null,
            'subject' => $m->subject ? ['id' => $m->subject->id, 'code' => $m->subject->code, 'name' => $m->subject->name, 'group' => $m->subject->group] : null,
            'topic' => $m->topic ? ['id' => $m->topic->id, 'name' => $m->topic->name] : null,
            'vocational' => $m->vocational ? ['id' => $m->vocational->id, 'name' => $m->vocational->name, 'kind' => $m->vocational->kind] : null,
        ];
    }

    /** Kartu produk katalog (MK-CT-03). */
    public static function card(Product $p): array
    {
        $p->loadMissing(['level', 'grade', 'subject', 'topic', 'vocational', 'creator.creatorProfile', 'published']);
        $v = $p->published;
        return [
            'id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'short_description' => $p->short_description,
            'cover' => self::img($p->cover_path), 'status' => $p->status,
            'creator' => ['name' => $p->creator->creatorProfile?->display_name ?? $p->creator->name, 'slug' => $p->creator->creatorProfile?->slug],
            'is_free' => $p->is_free, 'price_min' => $p->price_min, 'interaction_types' => $p->interaction_types ?? [], 'has_video' => $p->has_video,
            'activity_count' => $v?->activity_count, 'page_count' => $v?->page_count, 'version' => $v?->label,
            'rating_avg' => round($p->rating_avg, 1), 'rating_count' => $p->rating_count, 'acquisitions' => $p->acquisitions,
            'published_at' => $p->published_at?->toIso8601String(),
        ] + self::taxLabel($p);
    }

    public static function prices(MediaVersion $v, bool $activeOnly = true): array
    {
        $q = $v->prices()->with('policy');
        if ($activeOnly) {
            $q->where('active', true);
        }
        return $q->get()->filter(fn ($po) => ! $activeOnly || $po->policy->active)->sortBy('amount')->values()->map(fn ($po) => [
            'id' => $po->id, 'amount' => $po->amount, 'currency' => $po->currency, 'active' => $po->active,
            'license' => ['id' => $po->policy->id, 'code' => $po->policy->code, 'name' => $po->policy->name, 'scope' => $po->policy->scope, 'summary' => $po->policy->summary,
                'terms' => $po->policy->terms, 'device_limit' => $po->policy->device_limit, 'duration_days' => $po->policy->duration_days, 'upgrade_policy' => $po->policy->upgrade_policy],
        ])->all();
    }

    /** Versi lengkap untuk panel kreator/kurator. */
    public static function version(MediaVersion $v): array
    {
        $v->loadMissing(['level', 'grade', 'subject', 'topic', 'vocational', 'images', 'preview', 'reviews.actor']);
        return [
            'id' => $v->id, 'product_id' => $v->product_id, 'number' => $v->number, 'label' => $v->label, 'source' => $v->source,
            'status' => $v->status, 'status_label' => Workflow::VERSION_STATUS[$v->status] ?? $v->status, 'editable' => $v->editable(),
            'package' => $v->package_key ? ['hash' => $v->package_hash, 'size' => $v->package_size, 'name' => $v->original_name, 'schema_version' => $v->schema_version,
                'media_id' => $v->manifest['media_id'] ?? null, 'package_version' => $v->manifest['package_version'] ?? null, 'author' => $v->manifest['author'] ?? null,
                'school' => $v->manifest['school'] ?? null, 'generator' => $v->manifest['generator'] ?? null] : null,
            'min_player_version' => $v->min_player_version, 'page_count' => $v->page_count, 'activity_count' => $v->activity_count,
            'video_count' => $v->video_count, 'video_seconds' => $v->video_seconds, 'audio_count' => $v->audio_count,
            'interaction_types' => $v->interaction_types ?? [], 'page_index' => $v->page_index ?? [], 'validation' => $v->validation,
            'title' => $v->title, 'short_description' => $v->short_description, 'description' => $v->description,
            'education_level_id' => $v->education_level_id, 'grade_id' => $v->grade_id, 'subject_id' => $v->subject_id, 'topic_id' => $v->topic_id,
            'vocational_field_id' => $v->vocational_field_id, 'extra_classifications' => $v->extra_classifications ?? [],
            'objectives' => $v->objectives ?? [], 'duration_minutes' => $v->duration_minutes, 'language' => $v->language, 'keywords' => $v->keywords,
            'rights_declared' => $v->rights_declared, 'rights_note' => $v->rights_note, 'sources' => $v->sources ?? [], 'third_party_assets' => $v->third_party_assets ?? [],
            'school_role' => $v->school_role, 'preview_pages' => $v->preview_pages ?? [], 'preview_note' => $v->preview_note, 'changelog' => $v->changelog,
            'images' => $v->images->map(fn ($i) => ['id' => $i->id, 'kind' => $i->kind, 'url' => self::img($i->path), 'alt_text' => $i->alt_text, 'sort' => $i->sort])->values(),
            'prices' => self::prices($v, false),
            'preview' => $v->preview ? ['status' => $v->preview->status, 'error' => $v->preview->error, 'pages' => count($v->preview->pages ?? []), 'activity_sample' => $v->preview->activity_sample] : null,
            'reviews' => $v->reviews->map(fn ($r) => self::review($r))->values(),
            'missing' => $v->editable() ? Workflow::missing($v) : [],
            'submitted_at' => $v->submitted_at?->toIso8601String(), 'decided_at' => $v->decided_at?->toIso8601String(), 'published_at' => $v->published_at?->toIso8601String(),
            'created_at' => $v->created_at?->toIso8601String(), 'updated_at' => $v->updated_at?->toIso8601String(),
        ] + self::taxLabel($v);
    }

    public const DECISIONS = [
        'validasi_lulus' => 'Validasi otomatis lulus', 'validasi_gagal' => 'Validasi otomatis gagal', 'setujui' => 'Disetujui', 'revisi' => 'Revisi diminta',
        'tolak' => 'Ditolak', 'tangguhkan' => 'Ditangguhkan', 'tarik' => 'Ditarik', 'pulihkan' => 'Dipulihkan', 'arsipkan' => 'Diarsipkan', 'catatan' => 'Catatan',
    ];

    public static function review($r): array
    {
        return ['id' => $r->id, 'decision' => $r->decision, 'decision_label' => self::DECISIONS[$r->decision] ?? $r->decision, 'reason' => $r->reason,
            'checklist' => $r->checklist, 'evidence' => $r->evidence, 'actor' => $r->actor?->name ?? 'Sistem', 'version_id' => $r->media_version_id, 'created_at' => $r->created_at?->toIso8601String()];
    }
}
