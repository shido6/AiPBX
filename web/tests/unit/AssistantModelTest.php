<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/tests/Fixtures.php';
require_once __DIR__ . '/../../src/services/ai/AssistantModel.php';

/**
 * AI → Assistant: the model chain must work in both builds.
 *
 * The same file ships in the core tree and in the ai-assistant plugin, and the
 * plugin build reads its model from PluginManager. The core build has no
 * PluginManager at all, so the plugin layer is probed before it is loaded —
 * without that guard the require is a fatal error on every page that asks a
 * question, not a missing feature.
 */
final class AssistantModelTest extends TestCase
{
    public function testPluginLayerIsAbsentWithoutAPluginLoader(): void
    {
        $this->assertFileDoesNotExist(
            dirname(__DIR__, 2) . '/src/core/PluginManager.php',
            'the guard is only meaningful while the core has no plugin loader'
        );

        $method = new ReflectionMethod(AssistantModel::class, 'pluginChat');

        $this->assertNull($method->invoke(null), 'a missing loader must yield no layer, not a fatal');
    }

    public function testLayersSurviveWithoutAPluginLoader(): void
    {
        $method = new ReflectionMethod(AssistantModel::class, 'layers');
        $layers = $method->invoke(null);

        $this->assertIsArray($layers);
        foreach ($layers as $layer) {
            $this->assertIsCallable($layer);
        }
    }

    public function testAskIsNullRatherThanAnExceptionWhenNothingAnswers(): void
    {
        // Nothing is configured in the test database and no local runtime is
        // installed, so the contract is a null — the planner's own refusal is
        // then the answer.
        $this->assertNull(AssistantModel::ask('call 2001'));
    }
}
