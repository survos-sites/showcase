<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Component;
use App\Entity\Site;
use App\Enum\ComponentKind;
use App\Repository\ComponentRepository;
use App\Repository\SiteRepository;
use App\Service\ComponentIndex;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;

/**
 * Read-only MCP tools over showcase's index of every Survos/Museado repo, bundle and site.
 *
 * The point is to let an agent working in any app ask "does this already exist?"
 * before writing its own jsonl reader, importer, etc.
 */
final readonly class ShowcaseTools
{
    private const int OVERVIEW_LIMIT = 6000;

    public function __construct(
        private ComponentRepository $components,
        private SiteRepository $sites,
        private ComponentIndex $index,
    ) {
    }

    /**
     * @param string      $query words to look for in the package name, description and composer keywords, e.g. "jsonl" or "csv import"
     * @param string|null $kind  limit to one kind: bundle, library, app or plugin
     * @param int         $limit maximum number of results
     *
     * @return list<array<string, mixed>>
     */
    #[McpTool(
        name: 'component_find',
        title: 'Find an existing Survos bundle, library or app',
        description: 'Search every Survos/Museado package (bundles, libraries, apps) by name, description and keywords. Call this BEFORE writing a new reader, writer, importer, service or bundle: the code you need often already exists. Packages matching more of the words rank first.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function find(string $query, ?string $kind = null, int $limit = 20): array
    {
        $kindEnum = $this->kind($kind);
        $words = array_filter(preg_split('/\s+/', mb_strtolower(trim($query))) ?: []);

        $hits = [];
        foreach ($this->components->findAll() as $component) {
            if ($kindEnum && $component->kind !== $kindEnum) {
                continue;
            }
            $haystack = mb_strtolower(implode(' ', [
                $component->composerName,
                $component->name,
                $component->description,
                implode(' ', $component->tags),
            ]));
            $score = 0;
            foreach ($words as $word) {
                if (str_contains($haystack, $word)) {
                    $score += str_contains(mb_strtolower($component->composerName), $word) ? 10 : 3;
                }
            }
            if (0 === $score) {
                continue;
            }
            $hits[] = [$score - ($component->deprecated ? 100 : 0), $component];
        }

        usort($hits, fn (array $a, array $b) => [$b[0], $a[1]->composerName] <=> [$a[0], $b[1]->composerName]);

        return array_map(
            fn (array $hit) => $this->summary($hit[1]),
            array_slice($hits, 0, max(1, $limit)),
        );
    }

    /**
     * @param string $name composer name, e.g. "survos/jsonl-bundle", or just "jsonl-bundle"
     *
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'component_get',
        title: 'Details of one Survos package',
        description: 'Full details of one package: description, OVERVIEW.md, PLAN.md, local checkout, dependencies, which other packages require it, and its agent skills. Use after component_find, before using or changing the package.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function get(string $name): array
    {
        $component = $this->lookup($name);

        return $this->summary($component) + [
            'license' => $component->license,
            'minimumStability' => $component->minimumStability,
            'githubUrl' => $component->githubUrl,
            'dependencies' => $component->dependencies,
            'usedBy' => $this->index->usedBy($component),
            'overview' => $this->clip($component->overview),
            'plan' => $this->clip($component->plan),
        ];
    }

    /**
     * @param bool|null $running true for only the sites running on this machine's Symfony proxy, false for only the stopped ones
     *
     * @return list<array<string, mixed>>
     */
    #[McpTool(
        name: 'site_list',
        title: 'List deployed Survos sites',
        description: 'Every deployed site (Dokku app): its local .wip URL, production URL, Dokku host, whether it is running locally, and the package it is built from.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function sites(?bool $running = null): array
    {
        $result = [];
        foreach ($this->sites->findBy([], ['id' => 'ASC']) as $site) {
            if (null !== $running && $site->running !== $running) {
                continue;
            }
            $result[] = $this->siteSummary($site);
        }

        return $result;
    }

    /**
     * @param int $limit maximum number of bundles
     *
     * @return list<array<string, mixed>>
     */
    #[McpTool(
        name: 'skill_gaps',
        title: 'Bundles that ship no agent skill',
        description: 'Survos bundles and libraries with no skills/<name>/SKILL.md declared in composer.json extra.ai-mate.skills, most-required first. Agents in apps only learn a bundle exists through such a skill, so the top of this list is where they most often rewrite existing code. Use when asked to write or audit agent skills.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function skillGaps(int $limit = 25): array
    {
        $gaps = $this->index->skillGaps();

        return array_map(fn (array $g) => array_filter($g, fn ($v) => null !== $v), array_slice($gaps, 0, max(1, $limit)));
    }

    /** @return array<string, mixed> */
    private function summary(Component $component): array
    {
        return array_filter([
            'composerName' => $component->composerName,
            'kind' => $component->kind?->name,
            'description' => $component->description,
            'keywords' => $component->tags ?: null,
            'deprecated' => $component->deprecated ?: null,
            'localDir' => $component->localDir,
            'skills' => $this->index->skills($component) ?: null,
        ], fn ($v) => null !== $v);
    }

    /** @return array<string, mixed> */
    private function siteSummary(Site $site): array
    {
        return array_filter([
            'id' => $site->id,
            'package' => $site->composerName,
            'description' => $site->description,
            'running' => $site->running,
            'localUrl' => $site->running ? $site->localUrl : null,
            'productionUrl' => $site->productionUrl,
            'dokkuHost' => $site->dokkuHost,
            'deprecated' => $site->deprecated ?: null,
        ], fn ($v) => null !== $v);
    }

    private function lookup(string $name): Component
    {
        $name = trim($name);
        $component = $this->components->findOneBy(['composerName' => $name])
            ?? $this->components->find(str_replace('/', '__', $name));
        if ($component) {
            return $component;
        }

        $matches = array_values(array_filter(
            $this->components->findAll(),
            fn (Component $c) => str_ends_with($c->composerName, '/'.$name),
        ));
        if (1 === count($matches)) {
            return $matches[0];
        }
        if ($matches) {
            throw new ToolCallException(sprintf('"%s" is ambiguous: %s', $name, implode(', ', array_map(fn (Component $c) => $c->composerName, $matches))));
        }

        throw new ToolCallException(sprintf('No package "%s". Use component_find to search.', $name));
    }

    private function kind(?string $kind): ?ComponentKind
    {
        if (null === $kind || '' === $kind) {
            return null;
        }

        return match (strtolower($kind)) {
            'bundle', 'symfony-bundle' => ComponentKind::Bundle,
            'library' => ComponentKind::Library,
            'app', 'project', 'site' => ComponentKind::App,
            'plugin', 'composer-plugin' => ComponentKind::Plugin,
            default => throw new ToolCallException(sprintf('Unknown kind "%s": use bundle, library, app or plugin.', $kind)),
        };
    }

    private function clip(?string $text): ?string
    {
        if (null === $text || mb_strlen($text) <= self::OVERVIEW_LIMIT) {
            return $text;
        }

        return mb_substr($text, 0, self::OVERVIEW_LIMIT)."\n\n[truncated; read the file in localDir for the rest]";
    }
}
