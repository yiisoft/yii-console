<?php

declare(strict_types=1);

namespace Yiisoft\Yii\Console;

use Psr\Container\ContainerInterface;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\Exception\CommandNotFoundException;

use function array_shift;
use function explode;
use function sprintf;

final class CommandLoader implements CommandLoaderInterface
{
    /**
     * @var array<string, array{
     *     name: non-empty-string,
     *     aliases: non-empty-string[],
     *     class: class-string<Command>,
     *     hidden: bool,
     * }>
     */
    private array $commandMap;

    /**
     * @var string[]
     */
    private array $commandNames;

    private ?bool $symfonyConsoleVersionLess8 = null;

    /**
     * @param array<string, class-string<Command>> $commandMap An array with command names as keys and service ids as values.
     */
    public function __construct(private ContainerInterface $container, array $commandMap)
    {
        $this->setCommandMap($commandMap);
    }

    public function get(string $name): Command
    {
        if (!$this->has($name)) {
            throw new CommandNotFoundException(sprintf('Command "%s" does not exist.', $name));
        }

        $commandName = $this->commandMap[$name]['name'];
        $commandAliases = $this->commandMap[$name]['aliases'];
        $commandClass = $this->commandMap[$name]['class'];
        $commandHidden = $this->commandMap[$name]['hidden'];

        $description = $this->getCommandDescription($commandClass);
        if ($description === null) {
            return $this->getCommandInstance($name);
        }

        return new LazyCommand(
            $commandName,
            $commandAliases,
            $description,
            $commandHidden,
            fn() => $this->getCommandInstance($name),
        );
    }

    public function has(string $name): bool
    {
        return isset($this->commandMap[$name]);
    }

    public function getNames(): array
    {
        return $this->commandNames;
    }

    private function getCommandInstance(string $name): Command
    {
        $commandName = $this->commandMap[$name]['name'];
        $commandClass = $this->commandMap[$name]['class'];
        $commandAliases = $this->commandMap[$name]['aliases'];

        /** @var Command $command */
        $command = $this->container->get($commandClass);

        if ($command->getName() !== $commandName) {
            $command->setName($commandName);
        }

        if ($command->getAliases() !== $commandAliases) {
            $command->setAliases($commandAliases);
        }

        return $command;
    }

    /**
     * @param array<string, class-string<Command>> $commandMap
     */
    private function setCommandMap(array $commandMap): void
    {
        $this->commandMap = [];
        $this->commandNames = [];

        foreach ($commandMap as $name => $class) {
            $aliases = explode('|', $name);

            $hidden = false;
            if ($aliases[0] === '') {
                $hidden = true;
                array_shift($aliases);
            }

            $this->validateAliases($aliases);

            $primaryName = array_shift($aliases);

            $item = [
                'name' => $primaryName,
                'aliases' => $aliases,
                'class' => $class,
                'hidden' => $hidden,
            ];

            $this->commandMap[$primaryName] = $item;
            $this->commandNames[] = $primaryName;

            foreach ($aliases as $alias) {
                $this->commandMap[$alias] = $item;
            }
        }
    }

    /**
     * @param list<string> $aliases
     *
     * @phpstan-assert non-empty-list<non-empty-string> $aliases
     */
    private function validateAliases(array $aliases): void
    {
        if (empty($aliases)) {
            throw new RuntimeException('Do not allow empty command name or alias.');
        }
        foreach ($aliases as $alias) {
            if ($alias === '') {
                throw new RuntimeException('Do not allow empty command name or alias.');
            }
        }
    }

    /**
     * @param class-string<Command> $commandClass
     */
    private function getCommandDescription(string $commandClass): ?string
    {
        // @phpstan-ignore function.alreadyNarrowedType (method exists in Symfony Console < 8)
        $this->symfonyConsoleVersionLess8 ??= method_exists(Command::class, 'getDefaultDescription');

        if ($this->symfonyConsoleVersionLess8) {
            /**
             * @see https://github.com/yiisoft/yii-console/issues/229
             * @var string|null
             */
            // @phpstan-ignore staticMethod.notFound (Command::getDefaultDescription() was removed in Symfony 8; the branch is guarded by method_exists())
            return $commandClass::getDefaultDescription();
        }

        if ($attribute = (new ReflectionClass($commandClass))->getAttributes(AsCommand::class)) {
            return $attribute[0]->newInstance()->description;
        }

        return null;
    }
}
