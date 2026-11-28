<?php

declare(strict_types=1);

namespace Tests\Fixtures\Records;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use App\Models\Concerns\HasAttachments;
use App\Models\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * A team's record with history and files, shaped like a generated feature
 * model: what Client and Project will be. Aliased to `App\Models\Gadget` so
 * the `gadgets` type resolves. Anyone in its team may view and change it.
 *
 * @property string $id
 * @property string $name
 */
#[Fillable(['name'])]
class Gadget extends Model
{
    use Auditable;
    use BelongsToTeam;
    use HasAttachments;

    /** Called before RefreshDatabase opens its transaction; see CrossTeamTest. */
    public static function install(): void
    {
        if (! class_exists('App\\Models\\Gadget', false)) {
            class_alias(self::class, 'App\\Models\\Gadget');
        }

        Schema::create('gadgets', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        // Both names: a row resolves its policy by its real class, a type
        // string by the alias.
        Gate::policy(self::class, GadgetPolicy::class);
        Gate::policy('App\\Models\\Gadget', GadgetPolicy::class);
    }
}
