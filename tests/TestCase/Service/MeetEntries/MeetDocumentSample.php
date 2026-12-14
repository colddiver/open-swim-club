<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\MeetEntries;

use Dompdf\Dompdf;
use ZipArchive;

/**
 * A small invented meet document, made at run time as a PDF, a scan of nothing, or a Word file,
 * with a model's reading of it as the AI fixture provider would return it.
 *
 * Everything is fictional: the club, the pool, the people (an `example.invalid` address).
 */
final class MeetDocumentSample
{
    /** @var list<string> */
    public const LINES = [
        'Riverbend Winter Invitational',
        'Dates: Saturday, February 13 to Sunday, February 14, 2027',
        'Facility: Lakeside Aquatic Centre, 12 Harbour Road',
        'Course: Short course metres (25 m)',
        'Age-up date: ages as of February 13, 2027',
        'Entry deadline: entries are due by January 30, 2027',
        'Meet manager: Morgan Lee, meets@example.invalid',
        'Session 1 - Saturday February 13 - warm-up 8:00, start 9:00 - events 1 to 4',
        'Session 2 - Sunday February 14 - warm-up 8:00, start 9:00 - events 5 and 6',
        '1 Girls 11-12 200 Freestyle',
        '2 Boys 11-12 200 Freestyle',
        '3 Girls 13 & Over 50 Breaststroke',
        '4 Mixed 13 & Over 200 Freestyle Relay',
        '5 Girls 11-12 400 IM',
        '6 Boys 13 & Over 25 Butterfly',
        'Swimmers may enter a maximum of 3 individual events per day.',
        'Swimmers may enter event 2 or event 6, not both.',
        'Individual events $8.00 each',
        'Relays $12.00 per relay',
        'Swimmer surcharge $5.00 per swimmer',
        'Late entries $20.00',
        'Proof of time is required for the 400 IM.',
    ];

    public static function text(): string
    {
        return implode("\n", self::LINES);
    }

    /** The document as a PDF with a text layer. */
    public static function pdf(): string
    {
        $html = '<html><body style="font-family: DejaVu Sans; font-size: 11pt">';
        foreach (self::LINES as $line) {
            $html .= '<p style="margin:0 0 6px 0">' . htmlspecialchars($line) . '</p>';
        }
        $dompdf = new Dompdf();
        $dompdf->loadHtml($html . '</body></html>');
        $dompdf->render();

        return (string)$dompdf->output();
    }

    /** A PDF that is only a picture: what a scanner makes. */
    public static function scannedPdf(): string
    {
        $image = imagecreatetruecolor(400, 200);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 5, 20, 90, 'scan', (int)imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image);
        $png = (string)ob_get_clean();
        $dompdf = new Dompdf();
        $dompdf->loadHtml('<html><body><img src="data:image/png;base64,' . base64_encode($png) . '" width="400"></body></html>');
        $dompdf->render();

        return (string)$dompdf->output();
    }

    /** The document as a Word file, written to the given path. */
    public static function docx(string $path): void
    {
        $paragraphs = '';
        foreach (self::LINES as $line) {
            $paragraphs .= '<w:p><w:r><w:t xml:space="preserve">' . htmlspecialchars($line, ENT_XML1) . '</w:t></w:r></w:p>';
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString(
            'word/document.xml',
            '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $paragraphs . '</w:body></w:document>',
        );
        $zip->close();
    }

    /**
     * The model's reading, before code checks it.
     *
     * @return array<string, mixed>
     */
    public static function answer(): array
    {
        $event = fn(int $n, string $g, ?string $ages, int $d, string $s, string $q): array => [
            'number' => $n, 'gender' => $g, 'ages' => $ages, 'distance' => $d, 'stroke' => $s, 'quote' => $q,
        ];

        return [
            'meet' => [
                'name' => 'Riverbend Winter Invitational', 'name_quote' => 'Riverbend Winter Invitational',
                'start_date' => '2027-02-13', 'end_date' => '2027-02-14',
                'dates_quote' => 'Saturday, February 13 to Sunday, February 14, 2027',
                'course' => '25m', 'course_quote' => 'Short course metres (25 m)',
                'age_up_date' => '2027-02-13', 'age_up_quote' => 'ages as of February 13, 2027',
                'entry_deadline' => '2027-01-30', 'entry_deadline_quote' => 'entries are due by January 30, 2027',
                'change_deadline' => null, 'change_deadline_quote' => null,
                'manager_name' => 'Morgan Lee', 'manager_email' => 'meets@example.invalid',
                'manager_quote' => 'Meet manager: Morgan Lee, meets@example.invalid',
            ],
            'venue' => ['name' => 'Lakeside Aquatic Centre', 'address' => '12 Harbour Road', 'quote' => 'Facility: Lakeside Aquatic Centre, 12 Harbour Road'],
            'sessions' => [
                ['number' => 1, 'date' => '2027-02-13', 'warm_up' => '08:00', 'start' => '09:00', 'events' => [1, 2, 3, 4],
                    'quote' => 'Session 1 - Saturday February 13 - warm-up 8:00, start 9:00 - events 1 to 4'],
                ['number' => 2, 'date' => '2027-02-14', 'warm_up' => '08:00', 'start' => '09:00', 'events' => [5, 6],
                    'quote' => 'Session 2 - Sunday February 14 - warm-up 8:00, start 9:00 - events 5 and 6'],
            ],
            'events' => [
                $event(1, 'female', '11-12', 200, 'free', '1 Girls 11-12 200 Freestyle'),
                $event(2, 'male', '11-12', 200, 'free', '2 Boys 11-12 200 Freestyle'),
                $event(3, 'female', '13 & Over', 50, 'breast', '3 Girls 13 & Over 50 Breaststroke'),
                $event(4, 'mixed', '13 & Over', 200, 'free_relay', '4 Mixed 13 & Over 200 Freestyle Relay'),
                $event(5, 'female', '11-12', 400, 'im', '5 Girls 11-12 400 IM'),
                $event(6, 'male', '13 & Over', 25, 'fly', '6 Boys 13 & Over 25 Butterfly'),
            ],
            'limits' => [
                ['kind' => 'max_events', 'applies_to' => 'individual', 'scope' => 'day', 'session_number' => null,
                    'date' => null, 'count' => 3, 'events' => [],
                    'quote' => 'Swimmers may enter a maximum of 3 individual events per day.'],
                ['kind' => 'exclusive', 'applies_to' => 'individual', 'scope' => 'meet', 'session_number' => null,
                    'date' => null, 'count' => null, 'events' => [2, 6],
                    'quote' => 'Swimmers may enter event 2 or event 6, not both.'],
            ],
            'fees' => [
                ['label' => 'Individual events', 'amount' => 8, 'per' => 'event', 'quote' => 'Individual events $8.00 each'],
                ['label' => 'Relays', 'amount' => 12, 'per' => 'relay', 'quote' => 'Relays $12.00 per relay'],
                ['label' => 'Swimmer surcharge', 'amount' => 5, 'per' => 'swimmer', 'quote' => 'Swimmer surcharge $5.00 per swimmer'],
                ['label' => 'Late entries', 'amount' => 20, 'per' => 'late', 'quote' => 'Late entries $20.00'],
            ],
            'notes' => [
                ['text' => 'Proof of time is required for the 400 IM.', 'quote' => 'Proof of time is required for the 400 IM.'],
            ],
        ];
    }
}
