<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Component;
use App\Enum\ComponentKind;
use App\Repository\ComponentRepository;

/**
 * Cross-component facts that no single Component can answer on its own:
 * who requires a package, and which agent skills a package ships.
 */
final class ComponentIndex
{
    /** @var array<string, list<string>>|null composer name => composer names that require it */
    private ?array $dependents = null;

    public function __construct(
        private readonly ComponentRepository $components,
    ) {
    }

    /**
     * Packages that list $component in require or require-dev, sorted by name.
     *
     * @return list<string>
     */
    public function usedBy(Component $component): array
    {
        if (null === $this->dependents) {
            $this->dependents = [];
            foreach ($this->components->findAll() as $other) {
                $requires = array_keys(($other->composerJson['require'] ?? []) + ($other->composerJson['require-dev'] ?? []));
                foreach ($requires as $package) {
                    $this->dependents[$package][] = $other->composerName;
                }
            }
            foreach ($this->dependents as &$names) {
                sort($names);
            }
            unset($names);
        }

        return $this->dependents[$component->composerName] ?? [];
    }

    /**
     * Agent skills the package ships as <dir>/<name>/SKILL.md. The directories come from
     * composer.json extra.ai-mate.skills, which is what `vendor/bin/mate skills:install`
     * reads in the apps that install the package; "skills" is checked too, so a skill
     * written but not yet declared still shows up (see skillsDeclared()).
     *
     * @return list<string>
     */
    public function skills(Component $component): array
    {
        if (!$component->localDir) {
            return [];
        }

        $names = [];
        foreach (array_unique([...$this->declaredSkillDirs($component), 'skills']) as $dir) {
            foreach (glob($component->localDir.'/'.trim($dir, '/').'/*/SKILL.md') ?: [] as $file) {
                $names[] = basename(dirname($file));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * survos/* bundles and libraries whose skills an app would not receive: none written,
     * or written but not declared in extra.ai-mate.skills. Most-required first.
     *
     * @return list<array{composerName: string, usedBy: int, description: ?string, localDir: ?string, undeclaredSkills: ?list<string>}>
     */
    public function skillGaps(): array
    {
        $gaps = [];
        foreach ($this->components->findAll() as $component) {
            if (ComponentKind::App === $component->kind || $component->deprecated || !str_starts_with($component->composerName, 'survos/')) {
                continue;
            }
            $skills = $this->skills($component);
            if ($skills && $this->skillsDeclared($component)) {
                continue;
            }
            $gaps[] = [
                'composerName' => $component->composerName,
                'usedBy' => count($this->usedBy($component)),
                'description' => $component->description,
                'localDir' => $component->localDir,
                'undeclaredSkills' => $skills ?: null,
            ];
        }
        usort($gaps, fn (array $a, array $b) => [$b['usedBy'], $a['composerName']] <=> [$a['usedBy'], $b['composerName']]);

        return $gaps;
    }

    /** Whether composer.json declares the skills, so apps installing the package get them. */
    public function skillsDeclared(Component $component): bool
    {
        return [] !== $this->declaredSkillDirs($component);
    }

    /** @return list<string> */
    private function declaredSkillDirs(Component $component): array
    {
        $dirs = $component->composerJson['extra']['ai-mate']['skills'] ?? [];

        return is_array($dirs) ? array_values(array_filter($dirs, 'is_string')) : [];
    }
}
