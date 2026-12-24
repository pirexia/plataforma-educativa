<?php

namespace Tests\Support\Seed;

use App\Modules\FamUnit\Domain\Models\TermsVersion;

/**
 * REQ-SEED `OPEN-SEED-11`, `RN-SEED-20`: textos marcador de demostración, sin validez, escritos a mano en los cuatro
 * idiomas. No son textos legales: son contenido del centro ficticio y lo dicen en el título y en el cuerpo.
 */
final class FamilyTexts
{
    /** Marcador visible de cada idioma, al principio del título. */
    public const MARKERS = [
        'es-ES' => 'DEMOSTRACIÓN SIN VALIDEZ', 'en' => 'DEMONSTRATION, NOT VALID', 'de' => 'DEMONSTRATION, UNGÜLTIG', 'fr' => 'DÉMONSTRATION SANS VALIDITÉ',
    ];

    private const BODIES = [
        'es-ES' => 'Texto de demostración sin validez legal. No es un consentimiento ni una autorización real y no puede usarse con personas reales. Solo sirve para probar la plataforma con datos sintéticos.',
        'en' => 'Demonstration text with no legal validity. It is not a real consent or authorisation and must not be used with real people. It only serves to test the platform with synthetic data.',
        'de' => 'Demonstrationstext ohne rechtliche Gültigkeit. Er ist keine echte Einwilligung oder Vollmacht und darf nicht für echte Personen verwendet werden. Er dient ausschließlich dem Test der Plattform mit synthetischen Daten.',
        'fr' => 'Texte de démonstration sans valeur juridique. Il ne constitue ni un consentement ni une autorisation réels et ne doit pas être utilisé avec des personnes réelles. Il sert uniquement à tester la plateforme avec des données synthétiques.',
    ];

    private const SUBJECTS = [
        TermsVersion::KIND_IMAGE_WEB => [
            'es-ES' => 'Imagen en la web del centro', 'en' => 'Images on the school website', 'de' => 'Bilder auf der Schulwebsite', 'fr' => 'Image sur le site web de l’établissement',
        ],
        TermsVersion::KIND_IMAGE_SOCIAL => [
            'es-ES' => 'Imagen en las redes sociales del centro', 'en' => 'Images on the school social media', 'de' => 'Bilder in den sozialen Netzwerken der Schule', 'fr' => 'Image sur les réseaux sociaux de l’établissement',
        ],
        TermsVersion::KIND_PICKUP_AUTHORIZATION => [
            'es-ES' => 'Autorización de recogida', 'en' => 'Pick-up authorisation', 'de' => 'Abholvollmacht', 'fr' => 'Autorisation de sortie avec un tiers',
        ],
    ];

    /**
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_keys(self::SUBJECTS);
    }

    /**
     * @return array{title: array<string, string>, body: array<string, string>}
     */
    public static function for(string $kind): array
    {
        $title = [];

        foreach (self::MARKERS as $locale => $marker) {
            $title[$locale] = "{$marker}: ".self::SUBJECTS[$kind][$locale];
        }

        return ['title' => $title, 'body' => self::BODIES];
    }
}
