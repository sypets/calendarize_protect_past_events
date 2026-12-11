<?php

declare(strict_types=1);

namespace Sypets\CalendarizeProtectPastEvents\Command;

use HDNET\Calendarize\Command\CleanupCommandController as OriginalCleanupCommandController;
use HDNET\Calendarize\Domain\Repository\RawIndexRepository;
use HDNET\Calendarize\Service\IndexerService;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Persistence\Repository;
use Sypets\CalendarizeProtectPastEvents\Domain\Model\Event;

/**
 * Cleanup the event models.
 */
#[AsCommand(
    name: 'calendarize_protect_past_events:cleanup',
    description: 'Clean up calendarize events and consider the protected field',
)]
class CleanupCommandController extends OriginalCleanupCommandController
{
    public function __construct(
        PersistenceManager $persistenceManager,
        EventDispatcherInterface $eventDispatcher,
        RawIndexRepository $rawIndexRepository,
        IndexerService $indexerService,
        DataMapper $dataMapper,
    ) {
        parent::__construct(
            $persistenceManager,
            $eventDispatcher,
            $rawIndexRepository,
            $indexerService,
            $dataMapper
        );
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
            );
    }

    /**
     * Cleanup the event models.
     * Remove outdated events to keep a small footprint. This gain maybe a little more performance.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Cleanup outdated events');

        $repositoryName = $input->getOption('repositoryName');
        $mode = $input->getOption('modus');
        $waitingPeriod = (int)$input->getOption('waitingPeriod');
        $interactive = $input->getOption('interactive');

        /** @var Repository $repository */
        $repository = GeneralUtility::makeInstance($repositoryName);

        $io->section('Reindex events');
        // Index all events to start on a clean slate
        $this->indexerService->reindexAll();

        // repository name -> model name -> table name
        $io->section('Find outdated events');
        $objectType = ClassNamingUtility::translateRepositoryNameToModelName($repositoryName);
        $tableName = $this->dataMapper->getDataMap($objectType)->getTableName();

        $io->text('Tablename ' . $tableName);

        if (
            self::MODE_HIDDEN === $mode
            && !isset($GLOBALS['TCA'][$tableName]['ctrl']['enablecolumns']['disabled'])
        ) {
            $io->error('Cannot hide events due to missing hidden/disabled field.');

            return self::FAILURE;
        }

        // events uid, to be precise
        $events = $this->rawIndexRepository->findOutdatedEvents($tableName, $waitingPeriod);

        $io->text('Found ' . \count($events) . ' Events ready to process.');

        if (0 === \count($events) || true === $input->getOption('dry-run')) {
            return self::SUCCESS;
        }

        $io->section('Cleanup outdated events now');

        $count = 0;

        $io->section('Processing events');

        // climb through the events and hide/delete them
        foreach ($events as $event) {
            // @phpstan-ignore-next-line
            $model = $this->findEventModel($repository, (int)$event['foreign_uid']);
            if (!$model instanceof AbstractEntity) {
                $io->warning('Event with UID ' . (int)$event['foreign_uid'] . ' could not be loaded and is skipped.');
                continue;
            }

            if ($model instanceof Event && $model->isProtected()) {
                $io->writeln(sprintf('Event %d is protected, skipping', $model->getUid()));
                continue;
            }
            $io->writeln(sprintf('Processing event %d', $model->getUid()));
            if ($interactive) {
                $question = sprintf('Delete event with uid=%d?', $model->getUid());
                if ($mode === self::MODE_HIDDEN) {
                    $question = sprintf('Hide event with uid=%d?', $model->getUid());
                }
                if (!$this->askQuestion($input, $output, $question)) {
                    continue;
                }
            }
            $this->processEvent($repository, $model, $mode);
            $count ++;
        }
        $io->section('Summary');
        $io->text($count . ' events processed.');

        $this->persistenceManager->persistAll();

        $io->section('Reindex all events (again)');
        // after all this deleting ... reindex!
        $this->indexerService->reindexAll();

        return self::SUCCESS;
    }

    /**
     * Load the event model independent of storage page, language and the time/access based
     * enable fields (starttime, endtime, fe_group). The outdated events are selected via the
     * index table, which only respects the hidden and deleted flags. Respecting e.g. an endtime
     * in the past here would result in no model at all.
     */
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
