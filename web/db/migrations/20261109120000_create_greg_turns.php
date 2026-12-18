<?php

/**
 * AI → VoIP Engineer: the durable turn ledger.
 *
 * One row per chat turn, claimed before the model runs. turn_id is unique so a
 * retry returns the stored response; action_id is unique across turns so the
 * same side effect cannot be applied twice. The structured identity is here;
 * the permanent traffic record is still sys_audit_log (entity_type=turn).
 */

use Phinx\Migration\AbstractMigration;
use Phinx\Db\Adapter\MysqlAdapter;

final class CreateGregTurns extends AbstractMigration
{
    public function up(): void
    {
        $this->table('pbx_greg_turns', ['collation' => 'utf8mb4_general_ci', 'encoding' => 'utf8mb4'])
            ->addColumn('turn_id', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('action_id', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('question_hash', 'string', ['limit' => 64, 'null' => false, 'default' => ''])
            ->addColumn('engineer_key', 'string', ['limit' => 16, 'null' => false, 'default' => ''])
            ->addColumn('engineer_name', 'string', ['limit' => 64, 'null' => false, 'default' => ''])
            ->addColumn('model_source', 'string', ['limit' => 32, 'null' => false, 'default' => ''])
            ->addColumn('reviewer_name', 'string', ['limit' => 64, 'null' => false, 'default' => ''])
            ->addColumn('reviewer_source', 'string', ['limit' => 32, 'null' => false, 'default' => ''])
            ->addColumn('delegated', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('council_reviewed', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('council_agreed', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('council_reconciled', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'processing', 'null' => false])
            ->addColumn('response_json', 'text', ['limit' => MysqlAdapter::TEXT_MEDIUM, 'null' => true])
            ->addColumn('error_text', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addColumn('updated_at', 'datetime', ['null' => true])
            ->addIndex(['turn_id'], ['unique' => true])
            ->addIndex(['action_id'], ['unique' => true])
            ->addIndex(['engineer_key', 'created_at'])
            ->addIndex(['created_at'])
            ->create();
    }

    public function down(): void
    {
        $this->table('pbx_greg_turns')->drop()->save();
    }
}
