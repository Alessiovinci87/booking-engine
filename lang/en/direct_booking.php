<?php

// Direct bookings (M10, ADR-0022): A6 card with the QR code and names of the downloaded files.
return [
    'card' => [
        'title' => 'Book direct: :name',
        'headline' => 'Next time, book direct:',
        'benefits' => 'best price, no fees',
        'scan' => 'Scan the code with your phone camera',
    ],
    'files' => [
        'qr' => 'qr-book-:property-:locale',
        'card' => 'card-book-:property-:locale',
    ],
];
