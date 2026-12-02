-- 0007 · Código QR propio por documento.
-- Cada documento tiene un token aleatorio (32 bytes, base64url, 43 caracteres) que identifica
-- su acceso público. El QR codifica /Modulo Documentacion/Vista/documento.php?d=<token>:
-- el token es el único dato de la URL (sin ids ni rutas), y el servidor solo entrega ese PDF
-- si el documento está activo y no es confidencial.
ALTER TABLE documento
    ADD COLUMN token_qr        CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN token_qr_creado DATETIME NULL,
    ADD UNIQUE INDEX uq_documento_token_qr (token_qr);

-- Documentos existentes: un token distinto por fila (RANDOM_BYTES se evalúa en cada fila;
-- el índice único rechaza cualquier repetición).
UPDATE documento
   SET token_qr = REPLACE(REPLACE(TRIM(TRAILING '=' FROM TO_BASE64(RANDOM_BYTES(32))), '+', '-'), '/', '_'),
       token_qr_creado = NOW()
 WHERE token_qr IS NULL;
