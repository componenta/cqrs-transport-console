<?php

declare(strict_types=1);

use Componenta\CQRS\App\Command\Transport\Console\WorkerCommand;
use Componenta\CQRS\Command\CommandBusInterface;
use Componenta\CQRS\Command\Transport\CommandSerializerInterface;
use Componenta\CQRS\Command\Transport\OperationContextSerializerInterface;
use Componenta\CQRS\Command\Transport\TransportInterface;
use Componenta\CQRS\Command\Transport\TransportRegistryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

it('rejects negative worker limits before resolving a transport', function (string $option): void {
    $transports = $this->createMock(TransportRegistryInterface::class);
    $transports->expects($this->never())->method('has');
    $command = new WorkerCommand(
        $this->createStub(CommandBusInterface::class),
        $this->createStub(CommandSerializerInterface::class),
        $this->createStub(OperationContextSerializerInterface::class),
        $transports,
    );
    $tester = new CommandTester($command);

    $status = $tester->execute([$option => '-1']);

    expect($status)->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toContain('must be non-negative');
})->with([
    'sleep' => ['--sleep'],
    'command limit' => ['--limit'],
    'time limit' => ['--time-limit'],
    'memory limit' => ['--memory-limit'],
]);

it('rejects an overflowing memory limit and malformed numeric options before transport lookup', function (string $option, string $value, string $diagnostic): void {
    $registry = $this->createMock(TransportRegistryInterface::class);
    $registry->expects($this->never())->method('has');
    $tester = new CommandTester(new WorkerCommand(
        $this->createStub(CommandBusInterface::class),
        $this->createStub(CommandSerializerInterface::class),
        $this->createStub(OperationContextSerializerInterface::class),
        $registry,
    ));

    expect($tester->execute([$option => $value]))->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toContain($diagnostic);
})->with([
    ['--memory-limit', (string) PHP_INT_MAX, 'too large'],
    ['--limit', (string) PHP_INT_MAX . '0', 'outside the supported integer range'],
    ['--sleep', '0.5', 'must be an integer'],
]);


it('rejects a blank transport name before resolving the registry', function (string $name): void {
    $registry = $this->createMock(TransportRegistryInterface::class);
    $registry->expects($this->never())->method('has');
    $registry->expects($this->never())->method('get');
    $tester = new CommandTester(new WorkerCommand(
        $this->createStub(CommandBusInterface::class),
        $this->createStub(CommandSerializerInterface::class),
        $this->createStub(OperationContextSerializerInterface::class),
        $registry,
    ));
    expect($tester->execute(['transport' => $name]))->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toContain('Transport name must be a non-empty string');
})->with(['', " \t"]);

it('reports an unregistered transport without trying to resolve or poll it', function (): void {
    $registry = $this->createMock(TransportRegistryInterface::class);
    $registry->expects($this->once())->method('has')->with('missing')->willReturn(false);
    $registry->expects($this->never())->method('get');
    $tester = new CommandTester(new WorkerCommand(
        $this->createStub(CommandBusInterface::class),
        $this->createStub(CommandSerializerInterface::class),
        $this->createStub(OperationContextSerializerInterface::class),
        $registry,
    ));
    expect($tester->execute(['transport' => 'missing']))->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toContain("Transport 'missing' is not registered");
});

it('accepts zero-padded decimal options within the supported range', function (): void {
    $transport = $this->createMock(TransportInterface::class);
    $transport->expects($this->never())->method('get');
    $registry = $this->createStub(TransportRegistryInterface::class);
    $registry->method('has')->willReturn(true);
    $registry->method('get')->willReturn($transport);
    $tester = new CommandTester(new WorkerCommand(
        $this->createStub(CommandBusInterface::class),
        $this->createStub(CommandSerializerInterface::class),
        $this->createStub(OperationContextSerializerInterface::class),
        $registry,
    ));

    expect($tester->execute(['--sleep' => '002', '--limit' => '000', '--time-limit' => '003']))
        ->toBe(Command::SUCCESS)
        ->and($tester->getDisplay())->toContain('Time limit: 3 seconds', 'Limit reached: 0 commands');
});
