-- Reversión de 0007: quita el token QR por documento (los QR impresos dejan de funcionar).
ALTER TABLE documento
    DROP INDEX uq_documento_token_qr,
    DROP COLUMN token_qr_creado,
    DROP COLUMN token_qr;
