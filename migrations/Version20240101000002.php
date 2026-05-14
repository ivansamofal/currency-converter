<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20240101000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create exchange_rate table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<SQL
            CREATE TABLE exchange_rate (
                id                 INT             AUTO_INCREMENT NOT NULL,
                base_currency_id   INT             NOT NULL,
                target_currency_id INT             NOT NULL,
                rate               NUMERIC(20, 8)  NOT NULL,
                updated_at         DATETIME        NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                INDEX IDX_BASE_CURRENCY   (base_currency_id),
                INDEX IDX_TARGET_CURRENCY (target_currency_id),
                UNIQUE INDEX uq_base_target (base_currency_id, target_currency_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);

        $this->addSql(<<<SQL
            ALTER TABLE exchange_rate
                ADD CONSTRAINT FK_EXCHANGE_RATE_BASE
                    FOREIGN KEY (base_currency_id)   REFERENCES currency (id),
                ADD CONSTRAINT FK_EXCHANGE_RATE_TARGET
                    FOREIGN KEY (target_currency_id) REFERENCES currency (id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exchange_rate DROP FOREIGN KEY FK_EXCHANGE_RATE_BASE');
        $this->addSql('ALTER TABLE exchange_rate DROP FOREIGN KEY FK_EXCHANGE_RATE_TARGET');
        $this->addSql('DROP TABLE exchange_rate');
    }
}
