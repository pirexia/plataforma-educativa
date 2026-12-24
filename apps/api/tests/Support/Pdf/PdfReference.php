<?php

namespace Tests\Support\Pdf;

use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfProfile;
use Illuminate\Support\Facades\View;

/**
 * Documento de referencia en los cuatro idiomas (REQ-CORE/servicio-pdf.md §3.3, CA-PDF-001 y -002): usa el layout y la
 * hoja base reales. Sus textos son de prueba y no van a `lang/`; no lleva datos personales.
 */
final class PdfReference
{
    /** Los caracteres de CA-PDF-001. */
    public const CHARACTERS = 'ñ ç ß œ € ·';

    /** Filas suficientes para que haya segunda página (paginación y cabecera de tabla repetida). */
    private const ROWS = 60;

    public const TEXTS = [
        'es-ES' => [
            'title' => 'Documento de referencia',
            'logo' => 'Logotipo ficticio',
            'intro' => 'Texto sintético para comprobar la generación de documentos.',
            'table_heading' => 'Tabla de ejemplo',
            'caption' => 'Elementos inventados',
            'column_item' => 'Elemento',
            'column_note' => 'Observación',
            'item' => 'Número',
            'note' => 'Sin observaciones',
            'list_heading' => 'Lista de ejemplo',
            'first' => 'Primer punto de la relación',
            'second' => 'Segundo punto de la relación',
        ],
        'en' => [
            'title' => 'Reference document',
            'logo' => 'Fictitious logo',
            'intro' => 'Synthetic text to check document generation.',
            'table_heading' => 'Sample table',
            'caption' => 'Invented items',
            'column_item' => 'Item',
            'column_note' => 'Remark',
            'item' => 'Number',
            'note' => 'No remarks',
            'list_heading' => 'Sample list',
            'first' => 'First point of the listing',
            'second' => 'Second point of the listing',
        ],
        'de' => [
            'title' => 'Referenzdokument',
            'logo' => 'Fiktives Logo',
            'intro' => 'Synthetischer Text zur Prüfung der Dokumentenerstellung.',
            'table_heading' => 'Beispieltabelle',
            'caption' => 'Erfundene Einträge',
            'column_item' => 'Eintrag',
            'column_note' => 'Anmerkung',
            'item' => 'Nummer',
            'note' => 'Keine Anmerkungen',
            'list_heading' => 'Beispielliste',
            'first' => 'Erster Punkt der Aufzählung',
            'second' => 'Zweiter Punkt der Aufzählung',
        ],
        'fr' => [
            'title' => 'Document de référence',
            'logo' => 'Logo fictif',
            'intro' => 'Texte synthétique pour vérifier la génération des documents.',
            'table_heading' => 'Tableau d’exemple',
            'caption' => 'Éléments inventés',
            'column_item' => 'Élément',
            'column_note' => 'Remarque',
            'item' => 'Numéro',
            'note' => 'Aucune remarque',
            'list_heading' => 'Liste d’exemple',
            'first' => 'Premier point de la liste',
            'second' => 'Deuxième point de la liste',
        ],
    ];

    public static function document(string $locale, PdfProfile $profile): PdfDocument
    {
        View::addNamespace('pdf-test', __DIR__.'/views');

        $text = self::TEXTS[$locale];
        $html = View::make('pdf-test::reference', [
            'locale' => $locale,
            'title' => $text['title'],
            'text' => $text,
            'characters' => self::CHARACTERS,
            'rows' => self::ROWS,
        ])->render();

        return new PdfDocument($html, $locale, $profile, $text['title'], assets: [
            'logo.svg' => PdfSamples::svg('<rect width="10" height="10" fill="#1a1a1a"/><circle cx="5" cy="5" r="3" fill="#ffffff"/>'),
        ]);
    }
}
