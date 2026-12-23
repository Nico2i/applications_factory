<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;

/** Écrite avec l'API Schema pour fonctionner sur SQLite, MySQL et PostgreSQL. */
final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial';
    }

    public function up(Schema $schema): void
    {
        $user = $this->table($schema, 'app_user');
        $user->addColumn('username', 'string', ['length' => 100]);
        $user->addColumn('password', 'string', ['length' => 255]);
        $user->addColumn('roles', 'json');
        $user->addUniqueIndex(['username'], 'UNIQ_88BDF3E9F85E0677');

        $server = $this->table($schema, 'server');
        $server->addColumn('name', 'string', ['length' => 100]);
        $server->addColumn('environment', 'string', ['length' => 20]);
        $server->addColumn('host', 'string', ['length' => 255]);
        $server->addColumn('ssh_port', 'integer');
        $server->addColumn('ssh_user', 'string', ['length' => 64]);
        $server->addColumn('base_path', 'string', ['length' => 255]);
        $server->addColumn('php_binary', 'string', ['length' => 255]);
        $server->addColumn('web_user', 'string', ['length' => 64, 'notnull' => false]);
        $server->addColumn('web_server', 'string', ['length' => 10]);
        $server->addUniqueIndex(['name'], 'UNIQ_5A6DD5F65E237E06');

        $bundle = $this->table($schema, 'department_bundle');
        $bundle->addColumn('name', 'string', ['length' => 100]);
        $bundle->addColumn('description', 'text', ['notnull' => false]);
        $bundle->addColumn('package', 'string', ['length' => 190]);
        $bundle->addColumn('version_constraint', 'string', ['length' => 60]);
        $bundle->addColumn('repository_type', 'string', ['length' => 20, 'notnull' => false]);
        $bundle->addColumn('repository_url', 'string', ['length' => 255, 'notnull' => false]);
        $bundle->addColumn('bundle_class', 'string', ['length' => 255, 'notnull' => false]);
        $bundle->addColumn('config_yaml', 'text', ['notnull' => false]);
        $bundle->addColumn('routes_yaml', 'text', ['notnull' => false]);
        $bundle->addColumn('env_vars', 'text', ['notnull' => false]);
        $bundle->addColumn('enabled', 'boolean');
        $bundle->addColumn('selected_by_default', 'boolean');
        $bundle->addUniqueIndex(['package'], 'UNIQ_B161CD0DDE686795');

        $project = $this->table($schema, 'project');
        $project->addColumn('name', 'string', ['length' => 120]);
        $project->addColumn('slug', 'string', ['length' => 60]);
        $project->addColumn('description', 'text', ['notnull' => false]);
        $project->addColumn('symfony_version', 'string', ['length' => 10]);
        $project->addColumn('php_version', 'string', ['length' => 10]);
        $project->addColumn('locale', 'string', ['length' => 5]);
        $project->addColumn('timezone', 'string', ['length' => 60]);
        $project->addColumn('frontend', 'string', ['length' => 20]);
        $project->addColumn('sso', 'string', ['length' => 20]);
        $project->addColumn('sso_header', 'string', ['length' => 60]);
        $project->addColumn('oidc_portal_url', 'string', ['length' => 255, 'notnull' => false]);
        $project->addColumn('oidc_client_id', 'string', ['length' => 120, 'notnull' => false]);
        $project->addColumn('oidc_client_secret', 'text', ['notnull' => false]);
        $project->addColumn('options', 'json');
        $project->addColumn('extra_packages', 'text', ['notnull' => false]);
        $project->addColumn('gitlab_enabled', 'boolean');
        $project->addColumn('gitlab_group', 'string', ['length' => 255, 'notnull' => false]);
        $project->addColumn('gitlab_visibility', 'string', ['length' => 20]);
        $project->addColumn('default_branch', 'string', ['length' => 60]);
        $project->addColumn('gitlab_project_id', 'integer', ['notnull' => false]);
        $project->addColumn('gitlab_url', 'string', ['length' => 255, 'notnull' => false]);
        $project->addColumn('gitlab_clone_url', 'string', ['length' => 255, 'notnull' => false]);
        $project->addColumn('created_by', 'string', ['length' => 100, 'notnull' => false]);
        $project->addColumn('created_at', 'datetime_immutable');
        $project->addColumn('updated_at', 'datetime_immutable');
        $project->addUniqueIndex(['slug'], 'UNIQ_2FB3D0EE989D9B62');

        $link = $schema->createTable('project_department_bundle');
        $link->addColumn('project_id', 'integer');
        $link->addColumn('department_bundle_id', 'integer');
        $link->setPrimaryKey(['project_id', 'department_bundle_id']);
        $link->addIndex(['project_id'], 'IDX_85B29132166D1F9C');
        $link->addIndex(['department_bundle_id'], 'IDX_85B291322A78AE1F');
        $link->addForeignKeyConstraint('project', ['project_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_85B29132166D1F9C');
        $link->addForeignKeyConstraint('department_bundle', ['department_bundle_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_85B291322A78AE1F');

        $connection = $this->table($schema, 'database_connection');
        $connection->addColumn('project_id', 'integer');
        $connection->addColumn('name', 'string', ['length' => 40]);
        $connection->addColumn('environment', 'string', ['length' => 20]);
        $connection->addColumn('driver', 'string', ['length' => 20]);
        $connection->addColumn('host', 'string', ['length' => 255, 'notnull' => false]);
        $connection->addColumn('port', 'integer', ['notnull' => false]);
        $connection->addColumn('database_name', 'string', ['length' => 120]);
        $connection->addColumn('username', 'string', ['length' => 120, 'notnull' => false]);
        $connection->addColumn('password', 'text', ['notnull' => false]);
        $connection->addColumn('server_version', 'string', ['length' => 40, 'notnull' => false]);
        $connection->addColumn('create_if_missing', 'boolean');
        $connection->addIndex(['project_id'], 'IDX_BD7E7627166D1F9C');
        $connection->addForeignKeyConstraint('project', ['project_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_BD7E7627166D1F9C');

        $target = $this->table($schema, 'deployment_target');
        $target->addColumn('project_id', 'integer');
        $target->addColumn('server_id', 'integer');
        $target->addColumn('url', 'string', ['length' => 255, 'notnull' => false]);
        $target->addColumn('extra_env', 'text', ['notnull' => false]);
        $target->addIndex(['project_id'], 'IDX_880B671D166D1F9C');
        $target->addIndex(['server_id'], 'IDX_880B671D1844E6B7');
        $target->addForeignKeyConstraint('project', ['project_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_880B671D166D1F9C');
        $target->addForeignKeyConstraint('server', ['server_id'], ['id'], [], 'FK_880B671D1844E6B7');

        $run = $this->table($schema, 'generation_run');
        $run->addColumn('project_id', 'integer');
        $run->addColumn('status', 'string', ['length' => 20]);
        $run->addColumn('steps', 'json');
        $run->addColumn('error', 'text', ['notnull' => false]);
        $run->addColumn('created_by', 'string', ['length' => 100, 'notnull' => false]);
        $run->addColumn('created_at', 'datetime_immutable');
        $run->addColumn('started_at', 'datetime_immutable', ['notnull' => false]);
        $run->addColumn('finished_at', 'datetime_immutable', ['notnull' => false]);
        $run->addIndex(['project_id'], 'IDX_A7FEF094166D1F9C');
        $run->addForeignKeyConstraint('project', ['project_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_A7FEF094166D1F9C');

        $messages = $this->table($schema, 'messenger_messages');
        $messages->addColumn('body', 'text');
        $messages->addColumn('headers', 'text');
        $messages->addColumn('queue_name', 'string', ['length' => 190]);
        $messages->addColumn('created_at', 'datetime_immutable');
        $messages->addColumn('available_at', 'datetime_immutable');
        $messages->addColumn('delivered_at', 'datetime_immutable', ['notnull' => false]);
        $messages->addIndex(['queue_name', 'available_at', 'delivered_at', 'id'], 'IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750');
    }

    public function down(Schema $schema): void
    {
        foreach (['messenger_messages', 'generation_run', 'deployment_target', 'database_connection', 'project_department_bundle', 'project', 'department_bundle', 'server', 'app_user'] as $table) {
            $schema->dropTable($table);
        }
    }

    private function table(Schema $schema, string $name): Table
    {
        $table = $schema->createTable($name);
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->setPrimaryKey(['id']);

        return $table;
    }
}
