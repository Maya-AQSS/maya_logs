<?php

declare(strict_types=1);

return [
    'forbidden' => 'No tienes permiso para cambiar versiones.',
    'changes_off' => 'El servidor de este entorno no admite cambios desde el panel ahora mismo.',
    'busy' => 'Ya hay un cambio en marcha en este entorno. Espera a que acabe.',
    'finished' => 'Este cambio ya había terminado.',
    'unknown_version' => 'Esa versión no existe.',
    'already_running' => 'Esa versión ya es la que corre.',
    'wrong_direction' => 'La versión que corre ha cambiado mientras tanto. Vuelve a mirar la lista antes de seguir.',
    'no_image' => 'La imagen de esa versión no está disponible.',
    'not_tested' => 'A producción solo va una versión que corre bien en desarrollo o que ya estuvo en producción.',
    'no_tag' => 'No se sabe qué número le toca a esa versión. Ponle la etiqueta a mano.',
    'tag_changed' => 'A esa versión le toca ahora otro número. Vuelve a mirar la lista antes de seguir.',
    'not_claimed' => 'El servidor no recogió el cambio a tiempo. No se ha tocado nada.',
    'silent' => 'El servidor dejó de informar durante el cambio. Mira cómo ha quedado el entorno antes de repetirlo.',
];
