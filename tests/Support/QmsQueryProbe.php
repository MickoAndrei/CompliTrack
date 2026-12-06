<?php
namespace Tests\Support;

use MongoDB\Driver\Monitoring\{CommandSubscriber, CommandStartedEvent, CommandSucceededEvent, CommandFailedEvent};

final class QmsQueryProbe implements CommandSubscriber
{
    public int $count = 0;
    public float $milliseconds = 0;
    public array $counts = [];
    public function commandStarted(CommandStartedEvent $event): void {
        $this->count++;
        $command = $event->getCommandName();
        $collection = $event->getCommand()->$command ?? '';
        $key = $command.':'.(is_string($collection) ? $collection : '');
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
    public function commandSucceeded(CommandSucceededEvent $event): void { $this->milliseconds += $event->getDurationMicros() / 1000; }
    public function commandFailed(CommandFailedEvent $event): void {}
}
