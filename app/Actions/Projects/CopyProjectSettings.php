<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectCopyGroup;
use App\Models\Category;
use App\Models\ManagedScript;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Support\Collection;

/**
 * Gives a new project what another project of the same client already has,
 * group by group. Everything is copied once; the two projects share nothing
 * afterwards, and nothing is published.
 *
 * Services and scripts both bring the categories along (custom ones, the
 * preselection and the order), because a service needs its category. A
 * service a managed script runs with belongs to the scripts group. Text
 * overrides for a category or service the new project lacks are left out.
 */
final readonly class CopyProjectSettings
{
    /**
     * @param  array<int, ProjectCopyGroup>  $groups
     */
    public function execute(Project $from, Project $to, array $groups): void
    {
        $copy = fn (ProjectCopyGroup $group): bool => in_array($group, $groups, true);

        if ($copy(ProjectCopyGroup::Theme)) {
            $to->theme = $from->theme;
        }
        if ($copy(ProjectCopyGroup::Policy)) {
            $to->policy_default = $from->policy_default;
            $to->policy_regions = $from->policy_regions;
            $to->reask_after_reject_days = $from->reask_after_reject_days;
        }

        if ($copy(ProjectCopyGroup::Services) || $copy(ProjectCopyGroup::Scripts)) {
            $categories = $this->copyCategories($from, $to);
            $scripts = ManagedScript::query()->where('project_id', $from->id)->get();
            $scripted = $scripts->pluck('service_id')->all();

            $services = Service::query()->where('project_id', $from->id)->get()
                ->filter(fn (Service $service): bool => in_array($service->id, $scripted, true)
                    ? $copy(ProjectCopyGroup::Scripts)
                    : $copy(ProjectCopyGroup::Services));

            $copies = $services->mapWithKeys(fn (Service $service): array => [
                $service->id => $this->copyService($service, $to, $categories),
            ]);

            foreach ($scripts as $script) {
                $service = $copies->get($script->service_id);
                if ($service === null) {
                    continue;
                }
                $copied = $script->replicate();
                $copied->project_id = $to->id;
                $copied->service_id = $service->id;
                $copied->version = 1;
                $copied->save();
            }
        }

        if ($copy(ProjectCopyGroup::Texts)) {
            $to->texts = $this->texts($from->texts, $to);
        }

        $to->save();
    }

    /**
     * The categories of `$from` on `$to`, by key: the fixed four take the
     * preselection and order, custom ones are created.
     *
     * @return Collection<string, Category>
     */
    private function copyCategories(Project $from, Project $to): Collection
    {
        $existing = Category::query()->where('project_id', $to->id)->get()->keyBy('key');

        return Category::query()->where('project_id', $from->id)->orderBy('position')->get()
            ->mapWithKeys(function (Category $category) use ($existing, $to): array {
                $target = $existing->get($category->key) ?? $category->replicate()->fill(['project_id' => $to->id]);
                $target->fill([
                    'name' => $category->name,
                    'description' => $category->description,
                    'preselected' => $category->preselected,
                    'position' => $category->position,
                ])->save();

                return [$category->id => $target];
            });
    }

    /**
     * @param  Collection<string, Category>  $categories  by the source category's id; holds every one
     */
    private function copyService(Service $service, Project $to, Collection $categories): Service
    {
        $copied = $service->replicate();
        $copied->project_id = $to->id;
        $copied->category_id = $categories->get($service->category_id)->id;
        $copied->version = 1;
        $copied->save();

        return $copied;
    }

    /**
     * @param  array<string, array<string, string>>  $texts  locale => path => text
     * @return array<string, array<string, string>>
     */
    private function texts(array $texts, Project $to): array
    {
        $keys = [
            'categories' => Category::query()->where('project_id', $to->id)->pluck('key')->all(),
            'services' => Service::query()->where('project_id', $to->id)->pluck('key')->all(),
        ];

        $kept = array_map(fn (array $paths): array => array_filter(
            $paths,
            function (string $path) use ($keys): bool {
                [$area, $key] = explode('.', $path, 3) + [1 => ''];

                return ! isset($keys[$area]) || in_array($key, $keys[$area], true);
            },
            ARRAY_FILTER_USE_KEY,
        ), $texts);

        return array_filter($kept, fn (array $paths): bool => $paths !== []);
    }
}
