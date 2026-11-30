<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../src/services/GregTurnService.php';

/**
 * One turn, one durable row: a retry returns the first answer, a new turn
 * cannot reuse an action id, and the audit row names the engineer and model.
 */
final class GregTurnServiceTest extends TestCase
{
    private PDO $db;
    private array $duty;

    protected function setUp(): void
    {
        $this->db = getDB();
        $_SESSION = ['user_id' => 1, 'username' => 'tester', 'user_role' => 'admin'];
        $this->db->exec('DELETE FROM pbx_greg_turns');
        $this->db->exec("DELETE FROM sys_audit_log WHERE domain = 'greg' AND entity_type = 'turn'");
        $this->duty = ['key' => 'greg', 'name' => 'Greg', 'source' => 'bigpickle'];
    }

    protected function tearDown(): void
    {
        $this->db->exec('DELETE FROM pbx_greg_turns');
        $this->db->exec("DELETE FROM sys_audit_log WHERE domain = 'greg' AND entity_type = 'turn'");
    }

    public function testACompletedTurnIsReturnedAgainInsteadOfReRun(): void
    {
        $turn = GregTurnService::newKey();
        $this->assertNull(GregTurnService::begin($turn, '', 'Is the trunk up?', $this->duty));

        $row = $this->db->query("SELECT * FROM pbx_greg_turns WHERE turn_id = " . $this->db->quote($turn))->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('processing', $row['status']);
        $this->assertSame('Greg', $row['engineer_name']);
        $this->assertSame('bigpickle', $row['model_source']);

        GregTurnService::finish($turn, ['success' => true, 'message' => 'The trunk is up.'], $this->duty, 'bigpickle');

        $cached = GregTurnService::begin($turn, '', 'Is the trunk up?', $this->duty);
        $this->assertIsArray($cached);
        $this->assertSame('The trunk is up.', $cached['message']);
        $this->assertTrue($cached['idempotent']);

        $audit = $this->db->query(
            "SELECT * FROM sys_audit_log WHERE domain = 'greg' AND entity_type = 'turn' AND entity_id = " . $this->db->quote($turn)
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($audit);
        $this->assertStringContainsString('Greg', $audit['entity_label']);
        $this->assertStringContainsString('bigpickle', $audit['entity_label']);
    }

    public function testAProcessingTurnIsNotRunTwice(): void
    {
        $turn = GregTurnService::newKey();
        $this->assertNull(GregTurnService::begin($turn, '', 'Is the trunk up?', $this->duty));

        $this->expectException(CloudAiException::class);
        GregTurnService::begin($turn, '', 'Is the trunk up?', $this->duty);
    }

    public function testAnActionIdCannotBeReusedByAnotherTurn(): void
    {
        $action = 'action-' . bin2hex(random_bytes(8));
        $first = GregTurnService::newKey();
        $this->assertNull(GregTurnService::begin($first, $action, 'Apply the change.', $this->duty));
        GregTurnService::finish($first, ['success' => true, 'message' => 'Applied.'], $this->duty, 'bigpickle');

        $second = GregTurnService::newKey();
        $this->expectException(CloudAiException::class);
        GregTurnService::begin($second, $action, 'Apply the change again.', $this->duty);
    }

    public function testAnEngineerAndReviewerAreStoredOnTheTurn(): void
    {
        $turn = GregTurnService::newKey();
        $this->assertNull(GregTurnService::begin($turn, '', 'Why is the queue dropping calls?', $this->duty));

        GregTurnService::finish($turn, [
            'success' => true,
            'message' => 'The queue timeout is too short.',
            'council' => ['reviewed' => true, 'agreed' => true, 'reconciled' => false, 'with' => 'Mahir Gul'],
            '_reviewer_source' => 'system',
        ], $this->duty, 'bigpickle');

        $row = $this->db->query("SELECT * FROM pbx_greg_turns WHERE turn_id = " . $this->db->quote($turn))->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('Greg', $row['engineer_name']);
        $this->assertSame('bigpickle', $row['model_source']);
        $this->assertSame('Mahir Gul', $row['reviewer_name']);
        $this->assertSame('system', $row['reviewer_source']);
        $this->assertSame(1, (int) $row['council_reviewed']);
        $this->assertSame(1, (int) $row['council_agreed']);
    }
}
