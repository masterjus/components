<?php

declare(strict_types=1);

namespace Hypervel\Tests\Horizon\Unit;

use Hyperf\Context\ApplicationContext;
use Hyperf\Di\Container;
use Hyperf\Di\Definition\DefinitionSource;
use Hypervel\Config\Contracts\Repository as ConfigRepository;
use Hypervel\Foundation\Testing\Concerns\RunTestsInCoroutine;
use Hypervel\Horizon\Contracts\HorizonCommandQueue;
use Hypervel\Horizon\Contracts\MasterSupervisorRepository;
use Hypervel\Horizon\Contracts\SupervisorRepository;
use Hypervel\Horizon\MasterSupervisor;
use Hypervel\Tests\Horizon\UnitTestCase;
use Mockery as m;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * @internal
 * @coversNothing
 */
class MasterSupervisorTerminationTest extends UnitTestCase
{
    use RunTestsInCoroutine;

    public function testRequestedTerminationRunsOnTheLoopAndDoesNotPersistAgain()
    {
        $masters = m::spy(MasterSupervisorRepository::class);

        $commands = m::mock(HorizonCommandQueue::class);
        $commands->shouldReceive('flush');
        $commands->shouldReceive('pending')->andReturn([]);

        $supervisors = m::mock(SupervisorRepository::class);
        $supervisors->shouldReceive('longestActiveTimeout')->andReturn(0);

        $config = m::mock(ConfigRepository::class);
        $config->shouldReceive('get')->with('horizon.fast_termination', null)->andReturn(false);

        ApplicationContext::setContainer(new Container(new DefinitionSource([
            MasterSupervisorRepository::class => fn () => $masters,
            HorizonCommandQueue::class => fn () => $commands,
            SupervisorRepository::class => fn () => $supervisors,
            ConfigRepository::class => fn () => $config,
            EventDispatcherInterface::class => fn () => m::spy(EventDispatcherInterface::class),
        ])));

        $master = new MasterSupervisor();

        $master->requestTermination();

        // The request alone must not touch the record: the loop could still be persisting it.
        $masters->shouldNotHaveReceived('forget');
        $this->assertFalse($master->shouldExitLoop);

        $master->loop();

        $this->assertTrue($master->shouldExitLoop);
        $masters->shouldHaveReceived('forget')->once()->with($master->name);
        $masters->shouldNotHaveReceived('update');
    }
}
