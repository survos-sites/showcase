<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Component;
use App\Entity\Site;
use App\Enum\ComponentKind;
use App\Repository\ComponentRepository;
use App\Repository\SiteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Playwright\Configuration\PlaywrightConfigBuilder;
use Playwright\PlaywrightFactory;
use App\Service\SymfonyProxy;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Finder\Finder;
use function Symfony\Component\String\u;

final class AppService
{
    public function __construct(
        private readonly ComponentRepository $componentRepo,
        private readonly SiteRepository $siteRepo,
        private readonly EntityManagerInterface $em,
        private readonly ComponentIndex $componentIndex,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {}

    /** @return array<string, array{path: string, kind: ComponentKind}> */
    private function getSources(): array
    {
        $base = dirname($this->projectDir);

        return [
            'bundles'   => ['path' => "$base/mono/bu",  'kind' => ComponentKind::Bundle],
            'libraries' => ['path' => "$base/mono/lib", 'kind' => ComponentKind::Library],
            'apps'      => ['path' => $base,             'kind' => ComponentKind::App],
        ];
    }

    #[AsCommand('app:load', 'load survos components from local sources')]
    public function load(SymfonyStyle $io): int
    {
        $runningSites = $this->getProxySites($io);

        foreach ($this->getSources() as $label => ['path' => $path, 'kind' => $kind]) {
            if (!is_dir($path)) {
                $io->warning("Source path not found: $path");
                continue;
            }

            $dirs = (new Finder())->in($path)->directories()->depth(0);
            $io->isVerbose() && $io->section(ucfirst($label) . " ($path)");

            foreach ($dirs as $dir) {
                $this->loadComponent($dir->getRealPath(), $kind, $runningSites, $io);
            }
        }

        $this->em->flush();

        $io->success(sprintf(
            'Components: %d   Sites: %d',
            $this->componentRepo->count([]),
            $this->siteRepo->count([]),
        ));

        return Command::SUCCESS;
    }

    #[AsCommand('app:deprecate', 'mark a component as deprecated (excluded from updates)')]
    public function deprecate(SymfonyStyle $io, #[Argument('composer name, e.g. survos-sites/old-app')] string $composerName): int
    {
        $id = str_replace('/', '__', $composerName);
        $component = $this->componentRepo->find($id);
        if (!$component) {
            $io->error("Component not found: $composerName");
            return Command::FAILURE;
        }
        $component->deprecated = true;
        $this->em->flush();
        $io->success("Marked as deprecated: $composerName");
        return Command::SUCCESS;
    }

    #[AsCommand('app:update', 'run composer/server updates on loaded components')]
    public function update(SymfonyStyle $io): int
    {
        foreach ($this->componentRepo->findAll() as $component) {
            if (!$component->localDir || !is_dir($component->localDir)) {
                continue;
            }
            $io->writeln($component->composerName);
        }

        return Command::SUCCESS;
    }

    /**
     * One JPEG per Site, the top of the home page at a desktop viewport, for the search cards.
     * Playwright drives the installed Google Chrome (no chromedriver to keep in step), as
     * doc:screenshot does; .wip hosts go through the Symfony proxy.
     *
     * @param string[] $codes
     */
    #[AsCommand('app:skills', 'list survos bundles that ship no agent skill, most-required first')]
    public function skills(SymfonyStyle $io,
        #[Option('how many to list; 0 for all')] int $limit = 30,
    ): int {
        $gaps = $this->componentIndex->skillGaps();
        $shown = $limit > 0 ? array_slice($gaps, 0, $limit) : $gaps;

        $io->table(['package', 'used by', 'note', 'description'], array_map(fn (array $g) => [
            $g['composerName'],
            $g['usedBy'],
            $g['undeclaredSkills'] ? 'not in extra.ai-mate.skills: '.implode(', ', $g['undeclaredSkills']) : '',
            u($g['description'] ?? '')->truncate(60, '…'),
        ], $shown));
        $io->note(sprintf(
            '%d survos bundles/libraries give apps no skill. A bundle ships one as skills/<name>/SKILL.md plus composer.json "extra": {"ai-mate": {"skills": ["skills"]}}; apps install them with vendor/bin/mate discover.',
            count($gaps),
        ));

        return Command::SUCCESS;
    }

    #[AsCommand('app:screenshot', 'capture a screenshot of each Site for the search cards')]
    public function screenshot(
        SymfonyStyle $io,
        #[Argument('site codes, e.g. lingua kpa; every site when omitted')] array $codes = [],
        #[Option('capture production (https://<site>.survos.com) instead of the local .wip site')] bool $prod = false,
        #[Option('browser: chrome (installed Google Chrome) or chromium (vendor/bin/playwright-install chromium)')] string $channel = 'chrome',
    ): int {
        if (!class_exists(PlaywrightFactory::class)) {
            $io->error('Screenshots need playwright-php/playwright: composer require --dev playwright-php/playwright');

            return Command::FAILURE;
        }

        $sites = $codes !== [] ? $this->siteRepo->findBy(['id' => $codes]) : $this->siteRepo->findBy([], ['id' => 'ASC']);
        $dir = $this->projectDir.'/public/screenshots';
        is_dir($dir) || mkdir($dir, 0777, true);

        $config = PlaywrightConfigBuilder::create()->withHeadless(true);
        if ($channel !== 'chromium') {
            $config->withChannel($channel);
        }
        if (!$prod) {
            $config->withProxy('http://127.0.0.1:7080');
        }

        $captured = 0;
        $skipped = [];
        $failed = [];

        $playwright = PlaywrightFactory::create($config->build()); // keep referenced: dropping it stops the Node server
        $browser = $playwright->chromium()->launch();
        try {
            $context = $browser->newContext(['ignoreHTTPSErrors' => true, 'viewport' => ['width' => 1440, 'height' => 900]]);
            foreach ($sites as $site) {
                if (!$prod && !$site->running) {
                    $skipped[] = $site->id;
                    continue;
                }

                $url = $prod ? $site->productionUrl : $site->localUrl;
                $relative = sprintf('screenshots/%s.jpg', $site->id);
                $io->writeln(sprintf('  %-16s %s', $site->id, $url));

                $page = $context->newPage();
                try {
                    $response = $page->goto($url, ['waitUntil' => 'load', 'timeout' => 30000]);
                    if ($response !== null && $response->status() >= 400) {
                        // An error page (e.g. Cloudflare's 52x) is not a picture of the site.
                        $failed[$site->id] = sprintf('HTTP %d', $response->status());
                        continue;
                    }
                    try {
                        // Let late images and fonts land; pages that poll never go idle, so cap it.
                        $page->waitForLoadState('networkidle', ['timeout' => 5000]);
                    } catch (\Throwable) {
                    }
                    $page->screenshot("$dir/{$site->id}.jpg", ['type' => 'jpeg', 'quality' => 80]);
                } catch (\Throwable $e) {
                    // One site that will not load is a finding about that site, not a reason to stop.
                    $failed[$site->id] = strtok($e->getMessage(), "\n");
                    continue;
                } finally {
                    $page->close();
                }

                $site->screenshotPath = $relative;
                $site->screenshotAt = new \DateTimeImmutable();
                ++$captured;
            }
        } finally {
            $browser->close();
        }

        $this->em->flush();
        $io->success(sprintf('%d screenshot(s) written to public/screenshots/.', $captured));

        if ($skipped !== []) {
            $io->note(sprintf('Not running locally (use --prod, or start them): %s', implode(', ', $skipped)));
        }
        if ($failed !== []) {
            $io->warning(sprintf('%d site(s) did not render:', count($failed)));
            foreach ($failed as $code => $message) {
                $io->writeln(sprintf('  %-16s %s', $code, mb_substr((string) $message, 0, 110)));
            }

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /** @return array<string, int> siteCode => localPort */
    private function getProxySites(SymfonyStyle $io): array
    {
        try {
            return SymfonyProxy::getRunningCodes();
        } catch (\Throwable) {
            $io->isVerbose() && $io->warning('Symfony proxy not running — localPort will not be set');
            return [];
        }
    }

    /** @param array<string, int> $runningSites */
    private function loadComponent(string $dir, ComponentKind $sourceKind, array $runningSites, SymfonyStyle $io): ?Component
    {
        $composerFile = "$dir/composer.json";
        if (!file_exists($composerFile)) {
            return null;
        }

        $composerData = json_decode(file_get_contents($composerFile), true);
        $composerName = $composerData['name'] ?? null;

        // A missing `name` is normal for an application -- it is only required to
        // publish a package, and the Symfony skeleton does not add one. Bundles and
        // libraries do need it, so they still bail here. Falling back to the directory
        // is what the app is known by locally anyway (ssai, depot), and without this
        // they never became Components at all, so they could never become Sites either.
        if (!$composerName && ComponentKind::App === ($sourceKind)) {
            $composerName = 'local/' . basename($dir);
        }
        if (!$composerName) {
            return null;
        }

        // use composer type as the authority on kind
        $kind = ComponentKind::tryFrom($composerData['type'] ?? '') ?? $sourceKind;

        $code = str_replace('/', '__', $composerName);
        $component = $this->componentRepo->find($code) ?? new Component($composerName);
        if (!$this->em->contains($component)) {
            $this->em->persist($component);
        }

        $component->kind                = $kind;
        $component->name                = basename($dir);
        $component->localDir            = $dir;
        $component->composerJson        = $composerData;
        $component->description         = $composerData['description'] ?? null;
        $component->minimumStability    = $composerData['minimum-stability'] ?? null;

        foreach (['overview' => 'OVERVIEW.md', 'plan' => 'PLAN.md'] as $field => $file) {
            if (file_exists("$dir/$file")) {
                $component->$field = file_get_contents("$dir/$file");
            }
        }

        // App-kind only: read dokku remote from .git/config → create/update Site
        if ($kind === ComponentKind::App) {
            $this->loadSite($dir, $component, $runningSites);
        }

        $io->isVeryVerbose() && $io->writeln("  $composerName");

        return $component;
    }

    /** @param array<string, int> $runningSites */
    private function loadSite(string $dir, Component $component, array $runningSites): void
    {
        $gitConfig = "$dir/.git/config";
        if (!file_exists($gitConfig)) {
            return;
        }

        $ini = parse_ini_file($gitConfig, process_sections: true);
        $dokkuUrl = $ini['remote dokku']['url'] ?? null;
        if (!$dokkuUrl || !preg_match('/:([a-z0-9_-]+)$/i', $dokkuUrl, $m)) {
            return;
        }

        $siteCode = $m[1];
        $dokkuHost = preg_replace('/^.*@/', '', explode(':', $dokkuUrl)[0]);
        // "fsn1" is an ssh alias for fsn1.survos.com; count them as one host.
        if (!str_contains($dokkuHost, '.')) {
            $dokkuHost .= '.survos.com';
        }

        $site = $this->siteRepo->find($siteCode) ?? new Site($siteCode);
        if (!$this->em->contains($site)) {
            $this->em->persist($site);
        }

        $site->component  = $component;
        $site->dokkuHost  = $dokkuHost;
        $site->localPort  = $runningSites[$siteCode] ?? null;
        $site->running    = $site->localPort !== null;

        // Denormalized for search: only persisted columns are indexed and faceted.
        $site->name             = $component->name;
        $site->description      = $component->description;
        $site->composerName     = $component->composerName;
        $site->tags             = array_values($component->tags);
        $site->license          = is_array($component->composerJson['license'] ?? null)
            ? implode(' OR ', $component->composerJson['license'])
            : $component->license;
        $site->minimumStability = $component->minimumStability;
        $site->deprecated       = $component->deprecated;
    }
}
