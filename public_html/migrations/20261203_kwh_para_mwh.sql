-- Execute uma única vez no banco existente. Converte os valores de kWh para MWh.
ALTER TABLE producao_energia
    CHANGE COLUMN kwh_gerado mwh_gerado DECIMAL(14,5) UNSIGNED NOT NULL;

UPDATE producao_energia
SET mwh_gerado = mwh_gerado / 1000;
