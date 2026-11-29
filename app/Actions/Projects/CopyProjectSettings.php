<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectSection;
use App\Models\Category;
use App\Models\Project;
use App\Models\Service;
use App\Models\TcfSetting;
use Illuminate\Support\Arr;

/**
 * Copies sections of one project's settings onto another project of the
 * same team, replacing what the target had there. Rows are copied as
 * stored, so a column added to services, categories or TCF settings is
 * copied without a change here. Never publishes. Call it inside the
 * mutation's transaction.
 */
final readonly class CopyProjectSettings
{
    /** Columns a copied row never takes from its source. */
    private const array OWN = ['id', 'team_id', 'project_id', 'version', 'created_at', 'updated_at'];

    /**
     * @param  array<int, ProjectSection>  $sections
     */
    public function execute(Project $source, Project $target, array $sections): void
    {
        $this->copyColumns($source, $target, $sections);

        if (in_array(ProjectSection::Services, $sections, true)) {
            $this->copyServices($source, $target);
        }

        if (in_array(ProjectSection::Tcf, $sections, true)) {
            $this->copyTcf($source, $target);
        }
    }

    /**
     * The chosen sections' columns, plus every fillable column no section
     * names and that does not identify the site.
     *
     * @param  array<int, ProjectSection>  $sections
     */
    private function copyColumns(Project $source, Project $target, array $sections): void
    {
        $skipped = ProjectSection::IDENTITY;
        foreach (ProjectSection::cases() as $section) {
            if (! in_array($section, $sections, true)) {
                $skipped = [...$skipped, ...$section->columns()];
            }
        }

        $columns = array_diff($target->getFillable(), $skipped);
        $target->setRawAttributes([...$target->getAttributes(), ...Arr::only($source->getAttributes(), $columns)]);
        $target->save();
    }

    /**
     * Categories map by key: the target keeps its rows for keys the source
     * has, loses the others and gains the missing ones. Services are
     * replaced; they keep their keys, which the site markup names.
     */
    private function copyServices(Project $source, Project $target): void
    {
        $target->services()->get()->each->delete();

        $categories = $target->categories()->get()->keyBy('key');
        $wanted = $source->categories()->get();

        foreach ($categories as $key => $category) {
            if (! $wanted->contains('key', $key)) {
                $category->delete();
            }
        }

        $ids = [];
        foreach ($wanted as $from) {
            $category = $categories->get($from->key) ?? $this->newRow(new Category, $target);
            $this->fillFrom($category, $from)->save();
            $ids[$from->id] = $category->id;
        }

        foreach ($source->services()->get() as $from) {
            $service = $this->fillFrom($this->newRow(new Service, $target), $from);
            $service->setAttribute('category_id', $ids[$from->category_id]);
            $service->save();
        }
    }

    /** A source without saved TCF settings leaves the target on the defaults. */
    private function copyTcf(Project $source, Project $target): void
    {
        $from = $source->tcfSetting()->first();
        $current = $target->tcfSetting()->first();

        if ($from === null) {
            $current?->delete();

            return;
        }

        $this->fillFrom($current ?? $this->newRow(new TcfSetting, $target), $from)->save();
    }

    /**
     * @template T of Category|Service|TcfSetting
     *
     * @param  T  $row
     * @return T
     */
    private function newRow(Category|Service|TcfSetting $row, Project $target): Category|Service|TcfSetting
    {
        $row->setAttribute('project_id', $target->id);
        $row->team_id = $target->team_id;

        return $row;
    }

    /**
     * Stored values, so casts are not applied twice.
     *
     * @template T of Category|Service|TcfSetting
     *
     * @param  T  $row
     * @return T
     */
    private function fillFrom(Category|Service|TcfSetting $row, Category|Service|TcfSetting $from): Category|Service|TcfSetting
    {
        $row->setRawAttributes([...$row->getAttributes(), ...Arr::except($from->getAttributes(), self::OWN)]);

        return $row;
    }
}
