<?php

declare(strict_types=1);

use Componenta\CQRS\App\Command\Transport\Console\WorkerCommand;
use Componenta\CQRS\Command\CommandBusInterface;
use Componenta\CQRS\Command\Transport\CommandSerializerInterface;
use Componenta\CQRS\Command\Transport\Envelope;
use Componenta\CQRS\Command\Transport\OperationContextSerializerInterface;
use Componenta\CQRS\Command\Transport\TransportInterface;
use Componenta\CQRS\Command\Transport\TransportRegistryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

it('preserves the process execution time when rejecting invalid input', function (): void {
    $previous = (int) ini_get('max_execution_time');
    set_time_limit(12);
    try {
        $tester = new CommandTester(new WorkerCommand(
            $this->createStub(CommandBusInterface::class),
            $this->createStub(CommandSerializerInterface::class),
            $this->createStub(OperationContextSerializerInterface::class),
            $this->createStub(TransportRegistryInterface::class),
        ));

        expect($tester->execute(['--limit' => '-1']))->toBe(Command::FAILURE)
            ->and((int) ini_get('max_execution_time'))->toBe(12);
    } finally {
        set_time_limit($previous);
    }
});

it('releases the worker transport and restores the execution time on exit', function (bool $pollFails): void {
    $failure = $pollFails ? new RuntimeException('Transport temporarily unavailable.') : null;
    $workerTransport = null;
    $activeLimit = null;
    $registry = $this->createStub(TransportRegistryInterface::class);
    $registry->method('has')->willReturn(true);
    $registry->method('get')->willReturnCallback(static function () use ($failure, &$workerTransport, &$activeLimit): TransportInterface {
        $activeLimit = (int) ini_get('max_execution_time');
        $transport = new class ($failure) implements TransportInterface {
            public function __construct(private ?RuntimeException $failure) {}

            public function send(Envelope $envelope, int $delay = 0): Envelope { return $envelope; }

            public function get(): ?Envelope
            {
                if ($this->failure !== null) {
                    throw $this->failure;
                }

                return null;
            }

            public function ack(Envelope $envelope): void {}
            public function reject(Envelope $envelope): void {}
        };
        $workerTransport = WeakReference::create($transport);

        return $transport;
    });
    $tester = new CommandTester(new WorkerCommand(
        $this->createStub(CommandBusInterface::class),
        $this->createStub(CommandSerializerInterface::class),
        $this->createStub(OperationContextSerializerInterface::class),
        $registry,
    ));

    $previous = (int) ini_get('max_execution_time');
    set_time_limit(12);
    try {
        if ($failure === null) {
            expect($tester->execute(['--limit' => '0']))->toBe(Command::SUCCESS);
        } else {
            $caught = null;
            try {
                $tester->execute(['--limit' => '1']);
            } catch (RuntimeException $exception) {
                $caught = $exception;
            }
            expect($caught)->toBe($failure);
        }

        expect($activeLimit)->toBe(0)
            ->and($workerTransport)->toBeInstanceOf(WeakReference::class)
            ->and($workerTransport->get())->toBeNull()
            ->and((int) ini_get('max_execution_time'))->toBe(12);
    } finally {
        set_time_limit($previous);
    }
})->with([
    'command limit reached' => false,
    'poll fails' => true,
]);
