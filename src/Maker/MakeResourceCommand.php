<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Writes everything a resource needs, through the tagged generators. Registered in debug only.
 */
#[AsCommand(name: 'make:core:resource', description: 'Create a back-office resource: entity, form, definition, test, translations')]
final class MakeResourceCommand extends Command
{
    /**
     * @param iterable<ResourceFileGeneratorInterface> $generators
     */
    public function __construct(
        #[AutowireIterator(ResourceFileGeneratorInterface::TAG)]
        private readonly iterable $generators,
        private readonly string $projectDir,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('class', InputArgument::REQUIRED, 'Entity class, e.g. Product')
            ->addOption(
                'field',
                'f',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'name:type[:option][?], e.g. title:string:120, body:text?, category:relation:Category.name',
            )
            ->addOption('sortable', null, InputOption::VALUE_REQUIRED, 'Comma-separated sortable fields (indexed)', '')
            ->addOption('search', null, InputOption::VALUE_REQUIRED, 'Comma-separated searchable fields (indexed)', '')
            ->addOption('filter', null, InputOption::VALUE_REQUIRED, 'Comma-separated filterable fields (indexed)', '')
            ->addOption('api', null, InputOption::VALUE_NONE, 'Expose the resource on the JSON API')
            ->addOption('skip', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Generators to skip, e.g. --skip=test')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Root namespace of the application', 'App')
            ->setHelp(<<<'HELP'
                Types: string[:length], email, text, integer, decimal, boolean, date, datetime, relation:Target.labelField.
                A trailing "?" makes the field optional.

                  <info>%command.full_name% Product -f name:string:120 -f price:decimal -f category:relation:Category.name \\
                      --sortable=name,price --search=name --filter=price,category --api</info>

                Without --field, the fields are asked one by one. Existing files are never overwritten.
                HELP);
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if ([] !== $input->getOption('field')) {
            return;
        }

        $io = new SymfonyStyle($input, $output);
        $io->text('Add the fields, one per line as name:type[:option][?]. Leave empty to finish. Types: ' . implode(', ', FieldSpec::TYPES) . '.');
        $fields = [];
        while (true) {
            $answer = $io->ask('Field', null, static function (mixed $answer): ?string {
                if (!\is_string($answer) || '' === trim($answer)) {
                    return null;
                }
                // Asked again while the spec is invalid
                FieldSpec::parse($answer);

                return $answer;
            });
            if (!\is_string($answer) || '' === trim($answer)) {
                break;
            }
            $fields[] = $answer;
        }
        $input->setOption('field', $fields);

        if ('' === $input->getOption('sortable')) {
            $sortable = $io->ask('Sortable fields (comma-separated)', '');
            $input->setOption('sortable', \is_string($sortable) ? $sortable : '');
        }
        if ('' === $input->getOption('search')) {
            $search = $io->ask('Searchable fields (comma-separated)', '');
            $input->setOption('search', \is_string($search) ? $search : '');
        }
        if ('' === $input->getOption('filter')) {
            $filter = $io->ask('Filterable fields (comma-separated)', '');
            $input->setOption('filter', \is_string($filter) ? $filter : '');
        }
        if (true !== $input->getOption('api')) {
            $input->setOption('api', $io->confirm('Expose it on the JSON API?', false));
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $blueprint = $this->blueprint($input);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $skip = array_filter((array) $input->getOption('skip'), \is_string(...));
        $files = [];
        foreach ($this->generators as $generator) {
            if (!\in_array($generator->name(), $skip, true)) {
                array_push($files, ...$generator->generate($blueprint));
            }
        }

        // All or nothing: refuse before writing anything if one new file already exists
        $existing = array_filter($files, fn (GeneratedFile $file): bool => !$file->replace && is_file($this->projectDir . '/' . $file->path));
        if ([] !== $existing) {
            $io->error(['These files already exist, nothing was written:', ...array_map(static fn (GeneratedFile $file): string => $file->path, $existing)]);

            return Command::FAILURE;
        }

        foreach ($files as $file) {
            $this->filesystem->dumpFile($this->projectDir . '/' . $file->path, $file->content);
            $io->writeln(' <info>' . ($file->replace ? 'updated' : 'created') . '</info> ' . $file->path);
        }

        $io->success(\sprintf('Resource "%s" created.', $blueprint->name()));
        $io->text([
            'Next:',
            '  1. Review the generated files (constraints, labels, roles).',
            '  2. <comment>bin/console doctrine:migrations:diff</comment>, read the migration, then <comment>bin/console doctrine:migrations:migrate</comment>.',
            '  3. Run the generated test.',
        ]);

        return Command::SUCCESS;
    }

    private function blueprint(InputInterface $input): ResourceBlueprint
    {
        $class = $input->getArgument('class');
        $namespace = $input->getOption('namespace');
        $fields = array_map(FieldSpec::parse(...), array_values(array_filter((array) $input->getOption('field'), \is_string(...))));

        return new ResourceBlueprint(
            \is_string($class) ? $class : '',
            $fields,
            self::names($input->getOption('sortable')),
            self::names($input->getOption('search')),
            true === $input->getOption('api'),
            \is_string($namespace) ? $namespace : 'App',
            self::names($input->getOption('filter')),
        );
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $option): array
    {
        return \is_string($option) ? array_values(array_filter(array_map(trim(...), explode(',', $option)), static fn (string $name): bool => '' !== $name)) : [];
    }
}
