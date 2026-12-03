-- Execute uma única vez no banco existente. Os valores já estão em MW;
-- apenas renomeia a coluna para alinhar o nome com a unidade armazenada.
ALTER TABLE usinas
    CHANGE COLUMN capacidade_kw capacidade_mw DECIMAL(12,2) UNSIGNED NOT NULL;
