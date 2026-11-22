<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SiteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Survos\FieldBundle\Attribute\EntityMeta;
use Survos\FieldBundle\Attribute\Field;
use Survos\FieldBundle\Attribute\RouteIdentity;
use Survos\FieldBundle\Entity\RouteIdentityTrait;
use Survos\FieldBundle\Entity\RouteParametersInterface;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: SiteRepository::class)]
#[EntityMeta(icon: 'tabler:world', group: 'Components', description: 'Deployed instances of App-kind components')]
#[RouteIdentity(field: 'id')]
final class Site implements \Stringable, RouteParametersInterface
{
    use RouteIdentityTrait;
    // PK: dokku app name parsed from remote.dokku.url in .git/config, e.g. "lingua"
    // from: dokku@dokku.survos.com:lingua → "lingua"
    #[ORM\Id]
    #[ORM\Column(length: 128)]
    #[Groups(['site.read'])]
    #[Field(searchable: true, sortable: true, order: 1)]
    public readonly string $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(referencedColumnName: 'id', nullable: true)]
    public ?Component $component = null;

    // ── Copied from the Component on app:load ────────────────────────────────
    // Search only indexes persisted columns, so the card text and facets live here
    // rather than behind the $component relation.

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['site.read'])]
    #[Field(searchable: true, sortable: true, order: 2)]
    public ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['site.read'])]
    #[Field(searchable: true, order: 3)]
    public ?string $description = null;

    // composer name, e.g. "survos-sites/lingua"
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['site.read'])]
    #[Field(searchable: true, order: 4)]
    public ?string $composerName = null;

    /**
     * @var string[] composer.json keywords, shown on the card. Not a facet: the Doctrine
     * search adapter GROUPs BY the column, which Postgres cannot do on json, and the
     * auto-generated search has no multiValueFacets resolver to unnest it.
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    #[Groups(['site.read'])]
    public array $tags = [];

    #[ORM\Column(length: 64, nullable: true)]
    #[Groups(['site.read'])]
    #[Field(filterable: true, facet: true, order: 11)]
    public ?string $license = null;

    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['site.read'])]
    #[Field(filterable: true, facet: true, order: 12)]
    public ?string $minimumStability = null;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['site.read'])]
    #[Field(filterable: true, facet: true, order: 13)]
    public bool $deprecated = false;

    // dokku server hostname, e.g. "dokku.survos.com"
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['site.read'])]
    #[Field(filterable: true, facet: true, order: 14)]
    public ?string $dokkuHost = null;

    // port from Symfony proxy (:7080) — transient, updated on each app:load run
    #[ORM\Column(nullable: true)]
    #[Groups(['site.read'])]
    public ?int $localPort = null;

    // Persisted twin of $localPort !== null, so "running locally" can be a facet.
    #[ORM\Column(options: ['default' => false])]
    #[Groups(['site.read'])]
    #[Field(filterable: true, facet: true, order: 15)]
    public bool $running = false;

    // path under public/, e.g. "screenshots/lingua.jpg" (written by app:screenshot)
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['site.read'])]
    public ?string $screenshotPath = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['site.read'])]
    #[Field(sortable: true, order: 16)]
    public ?\DateTimeImmutable $screenshotAt = null;

    // ── Computed / virtual ────────────────────────────────────────────────────

    #[Groups(['site.read'])]
    public string $productionUrl {
        get => sprintf('https://%s.survos.com', $this->id);
    }

    #[Groups(['site.read'])]
    public string $localUrl {
        get => sprintf('https://%s.wip', $this->id);
    }

    // true when Symfony proxy reported this site running on last app:load
    public bool $isRunning {
        get => $this->running;
    }

    #[Groups(['site.read'])]
    public ?string $githubUrl {
        get => $this->composerName ? sprintf('https://github.com/%s', $this->composerName) : null;
    }

    public function __construct(string $id)
    {
        $this->id = $id;
    }

    public function __toString(): string
    {
        return $this->id;
    }
}
