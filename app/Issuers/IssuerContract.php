<?php

namespace App\Issuers;

interface IssuerContract
{
    /**
     * Unique slug identifier (e.g. "cemig", "enel").
     */
    public function slug(): string;

    /**
     * Human-readable name (e.g. "CEMIG", "ENEL").
     */
    public function name(): string;

    /**
     * Parse the email HTML body to extract invoice data.
     */
    public function parseEmail(string $html): ParsedInvoice;

    /**
     * Parse the PDF file to extract invoice data.
     */
    public function parsePdf(string $pdfPath): ParsedInvoice;

    /**
     * Password to unlock PDF attachments, if any.
     * Reads from .env using {SLUG}_PDF_PASSWORD convention.
     */
    public function pdfPassword(): ?string;
}