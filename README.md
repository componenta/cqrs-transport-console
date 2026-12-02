# Componenta CQRS Transport Console

Symfony Console worker command for Componenta App Console 6, Config 4, CQRS 5 and CQRS Transport 5.1. Requires 64-bit PHP 8.5.13 or newer in the PHP 8 line with the Filter extension. The supported Symfony Console versions are 7.4 and 8.x.

```bash
composer require componenta/cqrs-transport-console
```

The package targets the transport v5 worker contract. `WorkerCommand` builds a fail-closed `CommandWorker` and requires:

- `CommandBusInterface`;
- `CommandSerializerInterface`;
- `OperationContextSerializerInterface`;
- `TransportRegistryInterface`;
- `CommandMetadataProviderInterface` (defaults to `ReflectionCommandMetadataProvider`);
- optional `LoggerInterface`.

When upgrading direct constructor calls from 2.x, pass `contextSerializer` before `transports`. Use `metadata:` for the command metadata provider.

The Componenta Composer plugin loads the provider automatically. For a manual provider list, load it after `componenta/cqrs`, `componenta/cqrs-transport`, and `componenta/app-console`:

```php
return [
    new Componenta\CQRS\App\Transport\Console\ConfigProvider(),
];
```

The provider adds `Componenta\CQRS\App\Command\Transport\Console\WorkerCommand` to `console.commands`; the class also declares Symfony's `#[AsCommand(name: 'cqrs:worker')]` metadata.

The command argument is the **logical transport name**. `WorkerCommand` resolves that name through `TransportRegistryInterface` and passes both the transport object and the same name to `CommandWorker`. After deserializing the command and before dispatch, the worker verifies that the command's `#[Async(...)]` metadata targets exactly that transport. A command declared for `payments` therefore cannot be dispatched by an `emails` worker merely because a message appeared in the wrong queue. Command serializers remain responsible for safely constructing allowed command types.

The transport package supplies the default `OperationContextSerializerInterface`. Applications may replace it with an allowlisted serializer when operation attributes such as tenant, trace, or locale context must cross the async boundary.

`--time-limit` measures elapsed runtime with PHP's monotonic high-resolution clock and accounts for fractional seconds. A failure to read that clock ends the command with a runtime error. Limits are checked between deliveries, and a blocking transport call or idle sleep can extend the time to exit. A stop signal received during an empty poll skips the subsequent idle sleep, and an active delivery finishes its disposition. Command, time, memory, and idle-sleep limits accept non-negative decimal integers, including leading zeros.

The worker suspends PHP's execution time limit while it runs and restores the previous setting on exit.

Install the package only when the transport registry and command serializer are configured. It intentionally has no default queue or command serializer policy.

Run:

```bash
php bin/console.php cqrs:worker [transport]
```

The default logical transport name is `default`.
