<?php

/**
 * Format du billet PDF.
 *
 * Par défaut 105 × 182 mm : un format de billet, à mi-chemin entre l'A6 et le
 * talon de concert. Il tient dans une poche, se découpe proprement et coûte
 * nettement moins d'encre qu'une A4 pleine page.
 *
 * Pour revenir à une page classique : 210 × 297.
 * Le gabarit s'adapte tout seul — toutes ses dimensions sont proportionnelles
 * et TicketService vérifie après rendu que le billet tient sur une page.
 */
return [

    'page' => [
        'width' => (int) env('TICKET_PAGE_WIDTH', 105),   // mm
        'height' => (int) env('TICKET_PAGE_HEIGHT', 182), // mm
    ],

];
