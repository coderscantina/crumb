<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Publishing\Compiled;
use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\Publish;
use App\Enums\ProjectCopyGroup;
use App\Models\Project;
use App\Models\Publication;
use App\Models\User;

/**
 * Moves a test environment's banner to production (0026): every copy group
 * but links goes into production, then production publishes through the
 * normal path, the client's approval included. Production keeps its
 * identity, domains, links, cookie domain, group page, scan settings and
 * experiments. Visitors are asked again only when the scope changed by
 * content, as with any publish.
 *
 * `preview()` compiles what production would publish without writing
 * anything, for the promote review.
 */
final readonly class PromoteEnvironment
{
    /** What a promote copies. A copy of production starts with these and the links. */
    public const array GROUPS = [
        ProjectCopyGroup::Theme,
        ProjectCopyGroup::Services,
        ProjectCopyGroup::Scripts,
        ProjectCopyGroup::Policy,
        ProjectCopyGroup::Texts,
        ProjectCopyGroup::Locales,
        ProjectCopyGroup::Tcf,
    ];

    public function __construct(
        private CopyProjectSettings $copy,
        private CompileProject $compile,
        private Publish $publish,
    ) {}

    public function execute(Project $environment, Project $production, User $by): Publication
    {
        $this->copy->execute($environment, $production, self::GROUPS);

        $environment->promoted_at = now();
        $environment->save();

        return $this->publish->request($production->refresh(), $by);
    }

    /**
     * Production as it would compile after the promote: the environment's
     * banner on production's identity, links, TCF confirmation and running
     * experiment. An unsaved model with every relation set, so nothing is read
     * or written twice.
     */
    public function preview(Project $environment, Project $production): Compiled
    {
        $environment->loadMissing(['categories', 'services.category', 'managedScripts.service', 'tcfSetting']);
        $production->loadMissing(['tcfSetting', 'runningExperiment']);

        $candidate = $environment->replicate(['parent_id', 'environment', 'promoted_at']);
        foreach (['team_id', 'client_id', 'key', 'name', 'domains', 'privacy_policy_url', 'imprint_url', 'cookie_domain', 'group_url'] as $attribute) {
            $candidate->setAttribute($attribute, $production->getAttribute($attribute));
        }

        $tcf = $environment->tcfSetting?->replicate();
        if ($tcf !== null) {
            $tcf->resurface_link = (bool) $production->tcfSetting?->resurface_link;
        }

        $candidate->setRelations([
            'categories' => $environment->categories,
            'services' => $environment->services,
            'managedScripts' => $environment->managedScripts,
            'tcfSetting' => $tcf,
            'runningExperiment' => $production->runningExperiment,
        ]);

        return $this->compile->execute($candidate);
    }
}
