<?php
declare(strict_types=1);

namespace wise\workflow\test\Unit;

use PHPUnit\Framework\TestCase;
use wise\workflow\WorkflowRegistry;
use wise\workflow\guard\ExpressionGuard;
use wise\workflow\exception\WorkflowException;
use wise\workflow\listener\NotificationListener;
use wise\workflow\model\Place;
use wise\workflow\model\Transition;
use wise\workflow\Workflow;

class ReleaseAuditRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        WorkflowRegistry::clear();
        WorkflowRegistry::clearRegisteredPipes();
        $GLOBALS['__WF_CONFIG_OVERRIDE'] = ['permission' => ['allow_all' => true]];
    }

    protected function tearDown(): void
    {
        WorkflowRegistry::clear();
        WorkflowRegistry::clearRegisteredPipes();
        ExpressionGuard::setAllowedContextKeys(null);
        $GLOBALS['__WF_CONFIG_OVERRIDE'] = ['permission' => ['allow_all' => false]];
        \Mockery::close();
    }


    public function testWorkflowAddedCallbackInvokedOnAdd(): void
    {
        $called = [];
        WorkflowRegistry::registerWorkflowAddedCallback(static function ($workflow) use (&$called): void {
            $called[] = $workflow->getName();
        });
        WorkflowRegistry::add(new Workflow('callback_workflow'));
        $this->assertContains('callback_workflow', $called);
    }

    public function testRegistryJsonDecodeAcceptsArrayAndString(): void
    {
        $method = new \ReflectionMethod(WorkflowRegistry::class, 'decodeArrayField');
        $method->setAccessible(true);
        $arr = [['name' => 'draft']];
        $this->assertSame($arr, $method->invoke(null, $arr));
        $this->assertSame($arr, $method->invoke(null, json_encode($arr)));
        $this->assertSame([], $method->invoke(null, ''));
        $this->assertSame([], $method->invoke(null, null));
    }

    public function testPipePriorityUsesNumericOrderAndDeduplicates(): void
    {
        WorkflowRegistry::registerPipe('before_LoadMarking', 'App\\Pipes\\P10Pipe', 10);
        WorkflowRegistry::registerPipe('before_LoadMarking', 'App\\Pipes\\P2Pipe', 2);
        WorkflowRegistry::registerPipe('before_LoadMarking', 'App\\Pipes\\P2Pipe', 2);
        WorkflowRegistry::registerPipe('before_LoadMarking', 'App\\Pipes\\P2Pipe', 3);

        $pipes = WorkflowRegistry::getRegisteredPipes()['before_LoadMarking'] ?? [];
        $this->assertSame(['App\\Pipes\\P2Pipe', 'App\\Pipes\\P10Pipe'], $pipes);
    }

    public function testWorkflowSpecificPipeAndCustomPipelineResolved(): void
    {
        $workflow = new Workflow('order');
        $workflow->addPlace(new Place('draft'));
        $workflow->addPlace(new Place('review'));
        $workflow->addTransition(new Transition('submit', 'draft', 'review'));

        WorkflowRegistry::registerPipeFor('order', 'App\\Pipes\\SlaPipe', after: 'EvaluateGuards');

        $engine = new class extends \wise\workflow\WorkflowEngine {
            public function __construct() {}
        };
        $method = new \ReflectionMethod(\wise\workflow\WorkflowEngine::class, 'resolvePipes');
        $method->setAccessible(true);
        $pipes = $method->invoke($engine, $workflow);
        $idxGuard = array_search(\wise\workflow\pipes\EvaluateGuardsPipe::class, $pipes, true);
        $idxSla = array_search('App\\Pipes\\SlaPipe', $pipes, true);
        $this->assertNotFalse($idxGuard);
        $this->assertNotFalse($idxSla);
        $this->assertSame($idxGuard + 1, $idxSla);

        $custom = [\wise\workflow\pipes\FindTransitionPipe::class];
        WorkflowRegistry::registerPipeline('custom', $custom);
        $workflow->setMetadata(['pipeline' => 'custom']);
        $this->assertSame($custom, $method->invoke($engine, $workflow));
    }

    public function testUnknownIdentifierInComparisonThrowsInStrictMode(): void
    {
        $guard = new ExpressionGuard();
        $this->expectException(WorkflowException::class);
        $guard->evaluate('missing_key == 1', [], []);
    }

    public function testUnknownIdentifierInComparisonIsFalseInNonStrictMode(): void
    {
        $guard = new ExpressionGuard();
        $guard->setStrict(false);
        $this->assertFalse($guard->evaluate('missing_key == 1', [], []));
        $this->assertFalse($guard->evaluate('missing_key == missing_key', [], []));
    }

    public function testNotPrecedenceBeforeComparison(): void
    {
        $guard = new ExpressionGuard();
        $this->assertTrue($guard->evaluate('!context.vip == true', [], ['vip' => false]));
        $this->assertFalse($guard->evaluate('!context.vip == true', [], ['vip' => true]));
    }

    public function testInListSupportsCommaInsideQuotedValue(): void
    {
        $guard = new ExpressionGuard();
        $this->assertTrue($guard->evaluate("context.dept in ['a,b', 'c']", [], ['dept' => 'a,b']));
        $this->assertFalse($guard->evaluate("context.dept in ['a,b', 'c']", [], ['dept' => 'a']));
    }
}
