<?php

namespace App\Support;

/*
 * FPDF has no Composer package here, so it cannot be autoloaded: the require
 * has to run before the `extends` below is evaluated, which means at file
 * scope. See third_party/NOTICE.md for why FPDF specifically.
 */
require_once dirname(__DIR__, 2) . '/third_party/fpdf/fpdf.php';

/**
 * One training certificate, rendered exactly as the legacy generator rendered
 * it.
 *
 * ---------------------------------------------------------------------------
 * The layout is a reproduction, not a design
 * ---------------------------------------------------------------------------
 *
 * Every font, size, cell height and line of wording below is copied from
 * admin/hrd/generate_certificates.php, because the office already issues
 * certificates in this form and a reprint has to be indistinguishable from the
 * original. **Do not tidy the wording, re-space the cells or swap the font.**
 * "(Credit of [8] Technical Training Hours)" keeps its literal square brackets
 * for the same reason.
 *
 * What did change is where the names come from. The legacy endpoint took a
 * batch of names from an uploaded CSV and emitted one multi-page PDF per batch,
 * with nothing tying a page back to a participant row. Here each certificate is
 * a single page for one participant, named from that participant's own record
 * and recorded on `participants.cert_file`, so "who has a certificate, and for
 * what" is answerable from the database instead of from a filename.
 *
 * ---------------------------------------------------------------------------
 * No images, and why that matters
 * ---------------------------------------------------------------------------
 *
 * The legacy layout draws no image — its Header() has the logo call commented
 * out — so this one does not either. That is worth stating explicitly because
 * this host has neither GD nor Imagick: FPDF 1.86 can still embed JPEG and PNG
 * (it parses them itself, and extracts PNG alpha with zlib), so an image COULD
 * be added later, but only GIF is outright impossible. Check
 * CertificateServiceTest before adding one.
 */
class CertificatePdf extends \FPDF
{
    /** Whether the certificate fonts, which hold Western European letters only, have every character. */
    public static function canPrint(string $text): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && mb_convert_encoding(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') === $text;
    }

    /**
     * Reprinted at the top of every page by FPDF itself.
     *
     * Kept as a Header() override rather than being inlined after AddPage(),
     * which would render identically today but would silently stop repeating
     * if a certificate ever grew past one page.
     */
    public function Header(): void // phpcs:ignore
    {
        $this->SetFont('Arial', 'B', 12);
        $this->Cell(0, 10, 'Civil Service Commission National Capital Region', 0, 1, 'C');
        $this->Ln(10);
    }

    /**
     * Append one participant's certificate page.
     *
     * @param  string  $name  Already uppercased by the caller.
     * @param  string  $trainingName  The programme, as the participant's row stores it.
     * @param  string  $hours  Credited training hours.
     * @param  string  $trainingType  "Technical", "Foundation", …
     * @param  string  $date  The programme's dates, as text.
     */
    public function addCertificate(
        string $name,
        string $trainingName,
        string $hours,
        string $trainingType,
        string $date,
    ): void {
        $this->AddPage();

        $this->SetFont('Arial', 'B', 20);
        $this->Cell(0, 15, 'Certificate of Completion', 0, 1, 'C');

        $this->SetFont('Arial', '', 16);
        $this->Cell(0, 10, 'This is to certify that', 0, 1, 'C');
        $this->SetFont('Arial', 'B', 18);
        $this->Cell(0, 10, strtoupper($name), 0, 1, 'C');
        $this->SetFont('Arial', '', 16);
        $this->Cell(0, 10, 'for having successfully completed the', 0, 1, 'C');
        $this->SetFont('Arial', 'I', 16);
        $this->Cell(0, 10, $trainingName, 0, 1, 'C');
        $this->SetFont('Arial', '', 14);
        $this->Cell(0, 10, "(Credit of [$hours] $trainingType Training Hours)", 0, 1, 'C');
        $this->Cell(0, 10, 'conducted online by the', 0, 1, 'C');
        $this->Cell(0, 10, "Civil Service Commission National Capital Region on $date", 0, 1, 'C');
    }
}
