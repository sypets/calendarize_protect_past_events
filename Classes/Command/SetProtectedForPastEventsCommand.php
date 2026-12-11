<?php

declare(strict_types=1);

namespace Sypets\CalendarizeProtectPastEvents\Command;

use HDNET\Calendarize\Domain\Model\Event;
use HDNET\Calendarize\Domain\Model\Index;
use HDNET\Calendarize\Domain\Repository\EventRepository;
use HDNET\Calendarize\Domain\Repository\IndexRepository;
use HDNET\Calendarize\Service\IndexerService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\Generic\Typo3QuerySettings;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

/**
 * Set field tx_calendarize_domain_model_event.protected if event is used in 'Past' plugin
 *
 * !!! Only tx_calendarize_domain_model_event is handled.
 */
#[AsCommand(
    name: 'calendarize_protect_past_events:setprotected',
    description: 'Set tx_calendarize_domain_model_event.protected for used past events only.',
)]
class SetProtectedForPastEventsCommand extends Command
{
    protected const TABLE_NAME = 'tx_calendarize_domain_model_event';
    protected SymfonyStyle $io;

    public function __construct(
        private readonly IndexRepository $indexRepository,
        private readonly IndexerService $indexerService,
        private readonly DataMapper $dataMapper,
        private readonly ConnectionPool $connectionPool,
        private readonly FlexFormService $flexFormService,
        private readonly ConfigurationManagerInterface $configurationManager,
    ) {
        parent::__construct();
    }

    protected function configure()
    {
        parent::configure();
        $this
            ->addOption(
                'interactive',
                'i',
                InputOption::VALUE_NONE,
                'Interactive: ask before changes'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Dry-run'
            );
    }

    /**
     * Cleanup the event models.
     * Remove outdated events to keep a small footprint. This gain maybe a little more performance.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io = new SymfonyStyle($input, $output);

        $this->initializeConfigurationManager();

        $this->io->title('Set protected field for past events which are displayed in "Past events" plugin');

        $interactive = $input->getOption('interactive');
        $dryRun = $input->getOption('dry-run');

        $this->io->section('Reindex events');
        // Index all events to start on a clean slate
        $this->indexerService->reindexAll();

        $this->io->section('Start fetching plugins');

        // 1. fetch 'Past' plugins (which show events in the past)
        // 2. parse each plugin's FlexForm settings,
        // 3. and pass those exact constraints (pages, configuration, limit, sorting, listStartTime, and settings) into IndexRepository
        // 4. get past events with those containts

        $plugins = $this->fetchPastPlugins();
        $this->io->writeln('Number of plugins returned: ' . count($plugins));

        // Bypass storagePid restrictions in CLI context

        $querySettings = GeneralUtility::makeInstance(Typo3QuerySettings::class);
        $querySettings->setRespectStoragePage(false);
        $this->indexRepository->setDefaultQuerySettings($querySettings);

        $this->io->section('Start fetching events');
        $events = $this->fetchDisplayedPastEvents($plugins);

        $this->io->writeln('Number of events returned: ' . count($events));

        // repository name -> model name -> table name
        $this->io->section('Find used outdated events');

        if (0 === \count($events)) {
            $this->io->text('Found ' . \count($events) . '. Done.');
            return self::SUCCESS;
        }

        $this->io->text('Found ' . \count($events) . ' Events ready to process.');

        $this->io->section('Set protected for outdated events now');

        $count = 0;

        $this->io->section('Processing events');

        // climb through the events and hide/delete them
        foreach ($events as $eventUid => $event) {
            if (!method_exists($event, 'isProtected')) {
                $this->io->warning('Method isProtected does not exist in event: uid=' . $eventUid . ' class=' . get_class($event));
                continue;
            }
            if ($event->isProtected()) {
                $this->io->writeln(sprintf('Event %d is already protected, skipping', $event->getUid()));
                continue;
            }
            $this->io->writeln(sprintf('Processing event %d', $event->getUid()));

            if ($dryRun) {
                $this->io->writeln('Is dry-run, skipping');
            }

            if ($interactive) {
                $question = sprintf('Set protected for event with uid=%d?', $event->getUid());
                if (!$this->askQuestion($input, $output, $question)) {
                    continue;
                }
            }
            $this->setProtectedForEventByUid($event->getUid());
            $count ++;
        }

        $this->io->section('Summary');
        $this->io->writeln('Number of plugins returned: ' . count($plugins));
        $this->io->writeln('Number of events returned: ' . count($events));
        $this->io->text('Number of events processed:' . $count);

        return self::SUCCESS;
    }

    protected function setProtectedForEventByUid(int $uid): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_calendarize_domain_model_event');
        $queryBuilder
            ->update('tx_calendarize_domain_model_event')
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)
                )
            )
            ->set('protected', 1)
            ->executeStatement();
    }

    protected function initializeConfigurationManager(): void
    {
        // 1. Initialize backend authentication and attach a simulated BE ServerRequest
        //    to ConfigurationManager BEFORE instantiating any Extbase repository
        Bootstrap::initializeBackendAuthentication();
        $request = (new ServerRequest())
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $this->configurationManager->setRequest($request);
    }

    protected function findEventModel(Repository $repository, int $uid): ?object
    {
        $query = $repository->createQuery();
        $query->getQuerySettings()
            ->setRespectStoragePage(false)
            ->setRespectSysLanguage(false)
            ->setIgnoreEnableFields(true)
            ->setEnableFieldsToBeIgnored(['starttime', 'endtime', 'fe_group']);
        $query->matching($query->equals('uid', $uid));

        return $query->execute()->getFirst();
    }

    /**
     * @param array $plugins
     * @return CalendarizeEvent[]
     */
    protected function fetchDisplayedPastEvents(array $plugins): array
    {
        /** @var array<int, CalendarizeEvent> $events */
        $events = [];

        /** @var array<int, Index> $displayedIndices */
        $displayedIndices = [];

        foreach ($plugins as $pluginRow) {
            $this->io->writeln(sprintf(
                'plugin: uid=%d pid=%d sys_language_uid=%d CType=%s header=%s',
                $pluginRow['uid'],
                $pluginRow['pid'],
                $pluginRow['sys_language_uid'],
                $pluginRow['CType'] ?? '',
                $pluginRow['header']
            ));

            // Check if this plugin is configured as a "past" plugin
            if (($pluginRow['CType'] ?? '') !== 'calendarize_past') {
                continue;
            }

            $flexForm = $this->flexFormService->convertFlexFormContentToArray($pluginRow['pi_flexform'] ?? '');
            $settings = $flexForm['settings'] ?? [];
            $persistence = $flexForm['persistence'] ?? [];

            // Apply the plugin's exact storage PIDs
            $storagePids = GeneralUtility::intExplode(',', (string)($persistence['storagePid'] ?? ''), true);
            $this->io->writeln('setOverridePageIds: ' . implode(', ', $storagePids));
            $this->indexRepository->setOverridePageIds($storagePids !== [] ? $storagePids : null);

            // Apply the plugin's configured event types (e.g., Event, News, Pages)
            $indexTypes = GeneralUtility::trimExplode(',', (string)($settings['configuration'] ?? ''), true);
            $this->indexRepository->setIndexTypes($indexTypes);

            // Pass contentRecord & settings so category/custom slots filter identically to FE
            $this->indexRepository->setAdditionalSlotArguments([
                'contentRecord' => $pluginRow,
                'settings' => $settings,
            ]);

            // Apply sorting, limit, and listStartTime from the plugin FlexForm
            $sort = !empty($settings['sorting']) ? (string)$settings['sorting'] : QueryInterface::ORDER_ASCENDING;

            $indices = $this->indexRepository->findByPast(0, $sort);

            // Deduplicate by Index UID in case multiple past plugins display the same occurrence
            foreach ($indices as $index) {
                $indexUid = $index->getUid();
                if (isset($displayedIndices[$indexUid])) {
                    // already in list, skipping
                    continue;
                }
                $this->io->writeln('Add event to list: ' . $indexUid);
                $displayedIndices[$index->getUid()] = $index;

                if ($index->getForeignTable() !== self::TABLE_NAME) {
                    $this->io->writeln(sprintf('Event index %d has other table %s skipping'),
                        $indexUid, $index->getForeignTable());
                    continue;
                }

                $model = $index->getOriginalObject();
                $eventUid = $model->getUid();
                if (isset($events[$eventUid])) {
                    // is already in list, skip
                    continue;
                }
                if (!$model instanceof Event) {
                    $this->io->writeln('Skip event with UID ' . $eventUid . ', is not of type Event, is class:'
                        . get_class($model));
                    continue;
                }

                $events[$eventUid] = $model;
            }
        }
        return $events;
    }

    protected function fetchPastPlugins(): array
    {
        // Fetch all active Calendarize plugins from tt_content
        // Note: Default TYPO3 QueryBuilder automatically respects hidden, deleted, starttime, endtime
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $plugins = $queryBuilder
            ->select('*')
            ->from('tt_content')
            // join with pages to also exclude hidden pages
            ->join(
                'tt_content',
                'pages',
                'p',
                $queryBuilder->expr()->eq(
                    'p.uid',
                    $queryBuilder->quoteIdentifier('tt_content.pid'),
                ),
            )
            ->where(
                // Support newer Calendarize versions using dedicated CTypes
                $queryBuilder->expr()->like('CType', $queryBuilder->createNamedParameter('calendarize_past'))
            )
            ->executeQuery()
            ->fetchAllAssociative();
        return $plugins;
    }

    protected function askQuestion(InputInterface $input, OutputInterface $output, string $question): bool
    {
        $helper = new QuestionHelper();
        $question = new ConfirmationQuestion($question, false);

        if (!$helper->ask($input, $output, $question)) {
            return false;
        }
        return true;
    }
}
