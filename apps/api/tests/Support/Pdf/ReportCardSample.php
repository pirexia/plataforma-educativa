<?php

namespace Tests\Support\Pdf;

use App\Modules\Calif\Application\ReportCardTemplate;
use App\Modules\Core\Domain\CentreLogo;
use App\Support\Pdf\PdfDocument;
use Tests\Support\ImageFixtures;

/**
 * Boletín sintético (`REQ-SEED-005`: ningún dato real) maquetado con la plantilla real, para la conformidad
 * (`CA-CALIF-062`) y la medición (`CA-CALIF-063`).
 */
final class ReportCardSample
{
    private const SUBJECTS = ['Lengua', 'Matemáticas', 'Inglés', 'Francés', 'Deutsch', 'Historia', 'Biología', 'Física',
        'Química', 'Música', 'Plástica', 'Educación Física', 'Tecnología', 'Filosofía', 'Tutoría'];

    /** @param  'svg'|'png'|'webp'|null  $logo */
    public static function document(string $locale, ?string $logo = 'png'): PdfDocument
    {
        $comment = 'Trabaja con constancia, participa en clase y entrega las tareas a tiempo. ñ ç ß œ € ·';

        return (new ReportCardTemplate)->document($locale, [
            'centre' => 'Colegio Ficticio de Prueba',
            'student' => 'Alumno Ficticio Uno',
            'course' => 'Segundo',
            'group' => '2A',
            'evaluation' => 'Evaluación final',
            'rows' => array_map(static fn (string $subject, int $i): array => [
                'subject' => $subject, 'value' => (string) (5 + $i % 6), 'comment' => $comment,
            ], self::SUBJECTS, array_keys(self::SUBJECTS)),
            'tutors' => ['Tutora Ficticia'],
            'footer' => 'Pie ficticio del centro.',
        ], match ($logo) {
            'svg' => new CentreLogo('<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><circle cx="40" cy="40" r="36" fill="#1d3c6e"/></svg>', 'image/svg+xml'),
            'png' => new CentreLogo(ImageFixtures::png(400, 120), 'image/png'),
            'webp' => new CentreLogo(ImageFixtures::webp(400, 120), 'image/webp'),
            default => null,
        });
    }
}
