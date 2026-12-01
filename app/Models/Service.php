<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CatalogUpdates;
use App\Enums\ServiceLoad;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Kit\Reactive\Concurrency\Versioned;

/**
 * One vendor integration on a project's sites. `key` is what `data-crumb`
 * names in the site markup. A service added from the catalogue keeps its
 * `catalog_key`, which gives it the shipped description in every locale,
 * and the entry's version it holds (`catalog_version`, UpdateCatalogService).
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property string $category_id
 * @property string $key
 * @property string|null $catalog_key
 * @property string|null $catalog_version
 * @property CatalogUpdates $catalog_updates
 * @property string $name
 * @property string $vendor
 * @property string $description
 * @property string $privacy_policy_url
 * @property array<int, string> $hosts
 * @property array<int, array{name: string, retentionDays: int|null}> $cookies
 * @property array<int, array{type: string, key: string}> $storage
 * @property array<int, string> $consent_mode
 * @property int|null $tcf_vendor GVL vendor ID on TCF projects, set from the TCF settings
 * @property ServiceLoad $load when it runs; `tcf` takes effect only with a TCF vendor
 * @property int $version
 */
#[Fillable([
    'project_id', 'category_id', 'key', 'catalog_key', 'catalog_version', 'catalog_updates', 'name', 'vendor',
    'description', 'privacy_policy_url', 'hosts', 'cookies', 'storage', 'consent_mode', 'load',
])]
class Service extends Model
{
    use Auditable;
    use BelongsToTeam;

    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    use Versioned;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['load' => 'category', 'catalog_updates' => 'auto'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hosts' => 'array',
            'cookies' => 'array',
            'storage' => 'array',
            'consent_mode' => 'array',
            'tcf_vendor' => 'integer',
            'load' => ServiceLoad::class,
            'catalog_updates' => CatalogUpdates::class,
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
