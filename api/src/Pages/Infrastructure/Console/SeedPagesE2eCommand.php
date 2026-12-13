<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Console;

use App\Identity\Application\ActorOfEmail;
use App\Pages\Application\EditPage;
use App\Pages\Application\EditPageHandler;
use App\Pages\Application\GetPage;
use App\Portfolio\Application\CaseStudyAdminSummary;
use App\Portfolio\Application\CreateCaseStudy;
use App\Portfolio\Application\CreateCaseStudyHandler;
use App\Portfolio\Application\ListCaseStudies;
use App\Portfolio\Application\PublishCaseStudy;
use App\Portfolio\Application\PublishCaseStudyHandler;
use App\Reviews\Application\ChangeReviewSelection;
use App\Reviews\Application\ChangeReviewSelectionHandler;
use App\Reviews\Application\CreateReview;
use App\Reviews\Application\CreateReviewHandler;
use App\Reviews\Application\ListReviews;
use App\Reviews\Application\ReviewView;
use App\Shared\Domain\Actor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Contenu de démonstration des pages pour les tests de bout en bout et
 * Lighthouse : l'accueil de la maquette validée (accroche, étapes, chiffres
 * clés génériques, étude de cas « archilan.fr » publiée et mise en avant,
 * références, avis, appel à l'action), un contenu court pour Offre, À propos
 * et Réalisations (dont six chiffres aux unités de huit caractères, le cas le
 * plus large à 360 px), et deux avis de source vérifiable dont un seul affiché.
 * Tout passe par les services applicatifs, au nom du compte e2e de Jean :
 * versionné et journalisé comme une écriture de l'API. Refuse de tourner hors
 * APP_ENV=test ; relancée, elle ne recrée rien et ne touche pas une page qui
 * a déjà des blocs.
 */
#[AsCommand(name: 'app:e2e:seed-pages', description: 'Crée les pages, l\'étude de cas et les avis de démonstration des tests e2e (APP_ENV=test uniquement, après app:e2e:seed).')]
final class SeedPagesE2eCommand extends Command
{
    public const string OWNER_EMAIL = 'owner@e2e.test';
    public const string CASE_STUDY_SLUG = 'archilan-fr';
    /** Antidaté : publiée dès le premier passage, quel que soit le jour. */
    public const string PUBLISHED_AT = '2026-12-01T09:00:00+01:00';
    /** Date des chiffres de la maquette : jamais dans le futur d'un passage e2e. */
    public const string FIGURES_AS_OF = '2026-12-11';

    public const string DISPLAYED_REVIEW_URL = 'https://www.malt.fr/profile/demo-e2e/avis';
    public const string HIDDEN_REVIEW_URL = 'https://www.linkedin.com/in/demo-e2e/details/recommendations/';

    /** Identifiants fixes des blocs de l'accueil : chacun est aussi l'ancre de sa section. */
    public const string HOME_HERO = '5eed0000-0000-4000-8000-000000000101';
    public const string HOME_MESSAGE = '5eed0000-0000-4000-8000-000000000102';
    public const string HOME_PROOF = '5eed0000-0000-4000-8000-000000000103';
    public const string HOME_HOW = '5eed0000-0000-4000-8000-000000000104';
    public const string HOME_REFERENCES = '5eed0000-0000-4000-8000-000000000105';
    public const string HOME_REVIEWS = '5eed0000-0000-4000-8000-000000000106';
    public const string HOME_CTA = '5eed0000-0000-4000-8000-000000000107';
    public const string HOME_FIGURES = '5eed0000-0000-4000-8000-000000000108';
    public const string PORTFOLIO_FIGURES = '5eed0000-0000-4000-8000-000000000402';

    private const string CONTACT = 'mailto:jean.marius@dyosis.com';

    public function __construct(
        private readonly ActorOfEmail $actorOfEmail,
        private readonly CreateCaseStudyHandler $createCaseStudy,
        private readonly PublishCaseStudyHandler $publishCaseStudy,
        private readonly ListCaseStudies $listCaseStudies,
        private readonly CreateReviewHandler $createReview,
        private readonly ChangeReviewSelectionHandler $changeReviewSelection,
        private readonly ListReviews $listReviews,
        private readonly GetPage $getPage,
        private readonly EditPageHandler $editPage,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('test' !== $this->environment) {
            $io->error('Refusé : cette commande ne s\'exécute qu\'avec APP_ENV=test.');

            return Command::FAILURE;
        }

        $owner = ($this->actorOfEmail)(self::OWNER_EMAIL);
        if (!$owner instanceof Actor) {
            $io->error('Compte ' . self::OWNER_EMAIL . ' introuvable : lancez d\'abord app:e2e:seed.');

            return Command::FAILURE;
        }

        $this->entityManager->wrapInTransaction(function () use ($owner): void {
            $caseStudyId = $this->caseStudy($owner);
            $this->review($owner, $this->displayedReview(), true);
            $this->review($owner, $this->hiddenReview(), false);
            $this->page($owner, 'accueil', $this->home($caseStudyId));
            $this->page($owner, 'offre', $this->offer());
            $this->page($owner, 'a-propos', $this->about());
            $this->page($owner, 'realisations', $this->portfolio());
        });

        $io->success('Pages e2e prêtes.');

        return Command::SUCCESS;
    }

    /**
     * L'étude de cas « archilan.fr », publiée ; existante, elle est reprise telle quelle.
     */
    private function caseStudy(Actor $owner): string
    {
        $existing = array_find(
            ($this->listCaseStudies)(null),
            static fn(CaseStudyAdminSummary $summary): bool => self::CASE_STUDY_SLUG === $summary->slug,
        );
        if ($existing instanceof CaseStudyAdminSummary) {
            return $existing->id;
        }

        $created = ($this->createCaseStudy)(new CreateCaseStudy($this->caseStudyFields(), $owner));
        ($this->publishCaseStudy)(new PublishCaseStudy(
            $created->id,
            $created->version,
            new \DateTimeImmutable(self::PUBLISHED_AT),
            $owner,
        ));

        return $created->id;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function review(Actor $owner, array $fields, bool $displayed): void
    {
        $exists = array_any(
            ($this->listReviews)(),
            static fn(ReviewView $review): bool => $fields['sourceUrl'] === $review->content['sourceUrl'],
        );
        if ($exists) {
            return;
        }

        $review = ($this->createReview)(new CreateReview($fields, $owner));
        if ($displayed) {
            ($this->changeReviewSelection)(new ChangeReviewSelection($review->id, true, $review->version, $owner));
        }
    }

    /**
     * @param array{seoTitle: ?string, description: string, blocks: list<array<string, mixed>>} $content
     */
    private function page(Actor $owner, string $key, array $content): void
    {
        $page = ($this->getPage)($key);
        if ([] !== $page->content->blocks) {
            return;
        }

        ($this->editPage)(new EditPage($key, $page->version, $content, false, $owner));
    }

    /**
     * @return array<string, mixed>
     */
    private function caseStudyFields(): array
    {
        $figure = static fn(int|float $value, string $label, ?string $unit = null): array => [
            'value' => $value,
            'unit' => $unit,
            'approximate' => false,
            'label' => $label,
            'asOf' => self::FIGURES_AS_OF,
            'sourceUrl' => 'https://github.com/ArchiLAN-dev',
        ];

        return [
            'title' => 'archilan.fr',
            'slug' => self::CASE_STUDY_SLUG,
            'description' => 'La plateforme de l\'association ArchiLAN, construite seul avec des agents, sous contrôles bloquants à chaque pull request.',
            'client' => 'Association ArchiLAN',
            'period' => 'Depuis mai 2026',
            'role' => 'Président de l\'association, seul ingénieur',
            'summary' => 'Depuis mai 2026, seul, avec des agents : aucune fusion dans main n\'a pu contourner les contrôles depuis juillet 2026.',
            'body' => <<<'MD'
                Je préside l'association ArchiLAN et j'ai construit seul sa plateforme, avec des agents.

                ## Le contexte

                Une application PHP en DDD et Next.js, un orchestrateur en Go, un pont et des scripts en
                Python. J'en porte la responsabilité de bout en bout, du besoin à la prod, et le code est
                public.

                ## Ce qui bloque chaque pull request

                - l'analyse statique au niveau maximal ;
                - une règle d'architecture DDD exécutable ;
                - la suite de tests complète, parallélisée.

                Une release est publiée à chaque fusion d'une branche release dans main, après les mêmes
                contrôles.
                MD,
            'stack' => ['PHP', 'DDD', 'Next.js', 'Go', 'Python'],
            'figures' => [
                $figure(1142, 'pull requests fusionnées'),
                $figure(107, 'releases publiées'),
                $figure(4261, 'tests exécutés à chaque PR'),
                $figure(86.8, 'de couverture, mesurée sur develop', '%'),
            ],
            'links' => [['label' => 'Les dépôts d\'ArchiLAN', 'href' => 'https://github.com/ArchiLAN-dev']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function displayedReview(): array
    {
        return [
            'text' => 'Les contrôles posés sur notre intégration continue ont changé notre façon de livrer : plus rien n\'entre en production sans avoir été vérifié.',
            'author' => 'Client de démonstration',
            'authorRole' => 'CTO d\'une équipe produit',
            'source' => 'malt',
            'sourceUrl' => self::DISPLAYED_REVIEW_URL,
            'rating' => 5,
            'receivedOn' => '2026-11-20',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hiddenReview(): array
    {
        return [
            'text' => 'Des specs assez découpées pour que nos agents les exécutent sans dériver, et une équipe qui garde la main.',
            'author' => 'Second client de démonstration',
            'authorRole' => 'Responsable technique',
            'source' => 'linkedin',
            'sourceUrl' => self::HIDDEN_REVIEW_URL,
            'rating' => null,
            'receivedOn' => '2026-11-02',
        ];
    }

    /**
     * L'accueil de la maquette « Signature », sans ses textes à confirmer.
     *
     * @return array{seoTitle: ?string, description: string, blocks: list<array<string, mixed>>}
     */
    private function home(string $caseStudyId): array
    {
        return [
            'seoTitle' => null,
            'description' => 'Architecte et techlead freelance : j\'installe l\'ingénierie assistée par agents dans les équipes produit, sous contrôles bloquants.',
            'blocks' => [
                [
                    'id' => self::HOME_HERO,
                    'type' => 'hero',
                    'eyebrow' => null,
                    'title' => 'J\'installe l\'ingénierie assistée par agents dans les équipes produit.',
                    'lead' => 'Avec une qualité outillée, pas promise : chaque pull request passe des contrôles bloquants avant la prod. Architecte et techlead freelance, en remote ou en hybride depuis Clermont-Ferrand.',
                    'primaryCta' => ['label' => 'Parlons de votre équipe', 'href' => self::CONTACT],
                    'secondaryCta' => ['label' => 'Voir la preuve', 'href' => '#' . self::HOME_PROOF],
                    'portrait' => null,
                    // La signature affiche deja le nom : la bio ne le repete pas.
                    'bio' => 'Architecte et techlead · Clermont-Ferrand',
                ],
                [
                    'id' => self::HOME_MESSAGE,
                    'type' => 'steps',
                    'title' => 'Plus de code, sans perdre la main sur la prod',
                    'numbered' => false,
                    'items' => [
                        ['label' => '01 · Le problème', 'title' => 'Les assistants produisent beaucoup plus de code', 'text' => 'Et plus personne ne sait ce qui entre en production.'],
                        ['label' => '02 · Ce que j\'installe', 'title' => 'Des garde-fous exécutables', 'text' => 'Et des specs assez découpées pour qu\'un agent les exécute sans dériver.'],
                    ],
                ],
                [
                    'id' => self::HOME_FIGURES,
                    'type' => 'key_figures',
                    'eyebrow' => 'En chiffres',
                    'title' => 'Quelques repères',
                    'items' => [
                        ['value' => 12, 'unit' => null, 'label' => 'Modules', 'approximate' => false],
                        ['value' => 86.5, 'unit' => '%', 'label' => 'Couverture de tests', 'approximate' => false],
                        ['value' => 1500, 'unit' => null, 'label' => 'Tests automatisés', 'approximate' => true],
                        ['value' => 7, 'unit' => null, 'label' => 'Contrôles bloquants', 'approximate' => false],
                    ],
                    'footnote' => 'Chiffres de démonstration.',
                ],
                [
                    'id' => self::HOME_PROOF,
                    'type' => 'case_study_highlight',
                    'eyebrow' => '03 · La preuve',
                    'caseStudyId' => $caseStudyId,
                    'title' => 'archilan.fr : depuis mai 2026, seul, avec des agents',
                    'intro' => 'Je préside l\'association ArchiLAN et j\'ai construit seul sa plateforme. Une application PHP en DDD et Next.js, un orchestrateur en Go, un pont et des scripts en Python. J\'en porte la responsabilité de bout en bout, du besoin à la prod, et le code est public.',
                    'quote' => 'Le volume n\'est pas le mérite ; le mérite, c\'est que depuis juillet 2026, sur la plateforme, aucune fusion dans main n\'a pu contourner les contrôles.',
                    'checklist' => [
                        'title' => 'Ce qui bloque chaque pull request',
                        'items' => [
                            'PHPStan niveau max + strict-rules',
                            'Règle d\'architecture DDD exécutable',
                            'Rector en dry-run',
                            'Suite de tests complète, parallélisée',
                        ],
                        'footnote' => 'Une release est publiée à chaque fusion d\'une branche release dans main, après les mêmes contrôles.',
                    ],
                    'links' => [
                        ['label' => 'Les dépôts d\'ArchiLAN', 'href' => 'https://github.com/ArchiLAN-dev'],
                        ['label' => 'Le code de ce site', 'href' => 'https://github.com/MasterKafey/jean-marius.fr'],
                    ],
                ],
                [
                    'id' => self::HOME_HOW,
                    'type' => 'steps',
                    'title' => 'Comment on travaille',
                    'numbered' => true,
                    'items' => [
                        ['label' => null, 'title' => 'Audit court', 'text' => 'Quelques jours sur votre dépôt et votre CI : ce qui entre en prod sans contrôle, et les garde-fous à poser en premier. Livrable écrit.'],
                        ['label' => null, 'title' => 'Mise en place', 'text' => 'Les contrôles bloquants, la règle d\'architecture et le découpage en specs pour vos agents, dans votre équipe et avec elle.'],
                        ['label' => null, 'title' => 'Mission de 3 à 12 mois', 'text' => 'Techlead ou architecte, en remote ou en hybride depuis Clermont-Ferrand (Lyon et Paris ponctuellement).'],
                    ],
                ],
                [
                    'id' => self::HOME_REFERENCES,
                    'type' => 'references',
                    'title' => 'Références',
                    'items' => [
                        ['period' => 'Depuis 2026', 'title' => 'Plateforme média', 'text' => 'Tech lead et architecte, 6 millions de visites par mois.', 'caseStudyId' => null],
                        ['period' => '2024 – 2026', 'title' => 'Montelux, fintech', 'text' => 'Principal Engineer.', 'caseStudyId' => null],
                    ],
                    'footnote' => 'Et depuis 2018, plus de 150 développeurs formés.',
                ],
                [
                    'id' => self::HOME_REVIEWS,
                    'type' => 'reviews',
                    'title' => 'Ce qu\'en disent ceux qui ont travaillé avec moi',
                    'max' => 6,
                ],
                [
                    'id' => self::HOME_CTA,
                    'type' => 'cta',
                    'title' => 'Commencez par un audit court',
                    'text' => 'L\'état de votre chaîne de livraison et les trois garde-fous à poser en premier. Ensuite, si ça a du sens, une mission de 3 à 12 mois.',
                    'button' => ['label' => 'Demander un audit', 'href' => self::CONTACT],
                    'secondary' => ['label' => 'ou m\'écrire directement', 'href' => self::CONTACT],
                    'showAvailability' => true,
                ],
            ],
        ];
    }

    /**
     * @return array{seoTitle: ?string, description: string, blocks: list<array<string, mixed>>}
     */
    private function offer(): array
    {
        return [
            'seoTitle' => null,
            'description' => 'Un audit court de votre chaîne de livraison, la mise en place des garde-fous, puis une mission si ça a du sens.',
            'blocks' => [
                [
                    'id' => '5eed0000-0000-4000-8000-000000000201',
                    'type' => 'hero',
                    'eyebrow' => 'Offre',
                    'title' => 'Un audit court, puis les garde-fous qui comptent',
                    'lead' => 'J\'interviens dans votre équipe pour que le code produit avec des agents passe des contrôles bloquants avant la prod.',
                    'primaryCta' => ['label' => 'Demander un audit', 'href' => self::CONTACT],
                    'secondaryCta' => null,
                    'portrait' => null,
                    'bio' => null,
                ],
                [
                    'id' => '5eed0000-0000-4000-8000-000000000202',
                    'type' => 'rich_text',
                    'title' => 'Ce que couvre l\'audit',
                    'body' => "Quelques jours sur votre dépôt et votre intégration continue :\n\n- ce qui entre en prod sans contrôle ;\n- les garde-fous à poser en premier ;\n- un découpage en specs que vos agents exécutent sans dériver.\n\nLe livrable est écrit, et il vous reste.",
                ],
                [
                    'id' => '5eed0000-0000-4000-8000-000000000203',
                    'type' => 'faq',
                    'title' => 'Questions fréquentes',
                    'items' => [
                        ['question' => 'Travaillez-vous en remote ?', 'answer' => 'Oui, en remote ou en hybride depuis Clermont-Ferrand, avec Lyon et Paris ponctuellement.'],
                        ['question' => 'Faut-il déjà utiliser des agents ?', 'answer' => 'Non. L\'audit montre aussi où ils feraient gagner du temps sans risque pour la prod.'],
                    ],
                ],
                [
                    'id' => '5eed0000-0000-4000-8000-000000000204',
                    'type' => 'cta',
                    'title' => 'Commencez par un audit court',
                    'text' => null,
                    'button' => ['label' => 'Demander un audit', 'href' => self::CONTACT],
                    'secondary' => null,
                    'showAvailability' => true,
                ],
            ],
        ];
    }

    /**
     * @return array{seoTitle: ?string, description: string, blocks: list<array<string, mixed>>}
     */
    private function about(): array
    {
        return [
            'seoTitle' => null,
            'description' => 'Architecte et techlead freelance, tech lead d\'une plateforme média, président de l\'association ArchiLAN.',
            'blocks' => [
                [
                    'id' => '5eed0000-0000-4000-8000-000000000301',
                    'type' => 'hero',
                    'eyebrow' => 'À propos',
                    'title' => 'Jean Marius, architecte et techlead',
                    'lead' => 'Tech lead et architecte d\'une plateforme média à 6 millions de visites par mois, après Montelux (fintech) comme Principal Engineer.',
                    'primaryCta' => ['label' => 'Parlons de votre équipe', 'href' => self::CONTACT],
                    'secondaryCta' => null,
                    'portrait' => null,
                    'bio' => null,
                ],
                [
                    'id' => '5eed0000-0000-4000-8000-000000000302',
                    'type' => 'rich_text',
                    'title' => 'Ce que je fais',
                    'body' => "J'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée.\n\nJe préside aussi l'association ArchiLAN, dont j'ai construit seul la plateforme. Depuis 2018, j'ai formé plus de 150 développeurs.",
                ],
            ],
        ];
    }

    /**
     * @return array{seoTitle: ?string, description: string, blocks: list<array<string, mixed>>}
     */
    private function portfolio(): array
    {
        return [
            'seoTitle' => null,
            'description' => 'Des études de cas chiffrées et sourcées, sur des plateformes livrées sous contrôles bloquants.',
            'blocks' => [
                [
                    'id' => '5eed0000-0000-4000-8000-000000000401',
                    'type' => 'rich_text',
                    'title' => null,
                    'body' => 'Des études de cas chiffrées, avec la date et la source de chaque chiffre.',
                ],
                [
                    // Six chiffres, unités de huit caractères (le maximum) : à 360 px,
                    // l'unité passe sous le nombre, rien n'est rogné.
                    'id' => self::PORTFOLIO_FIGURES,
                    'type' => 'key_figures',
                    'eyebrow' => null,
                    'title' => 'Chiffres de démonstration',
                    'items' => [
                        ['value' => 250000, 'unit' => 'requêtes', 'label' => 'par jour', 'approximate' => true],
                        ['value' => 1200, 'unit' => 'fichiers', 'label' => 'versionnés', 'approximate' => false],
                        ['value' => 48, 'unit' => 'branches', 'label' => 'actives', 'approximate' => false],
                        ['value' => 3600, 'unit' => 'messages', 'label' => 'traités', 'approximate' => false],
                        ['value' => 120, 'unit' => 'versions', 'label' => 'publiées', 'approximate' => false],
                        ['value' => 15, 'unit' => 'machines', 'label' => 'en service', 'approximate' => false],
                    ],
                    'footnote' => null,
                ],
            ],
        ];
    }
}
