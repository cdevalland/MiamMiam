<?php
require __DIR__ . '/inc/init.php';

if (est_post() && csrf_ok()) {
    fermer_appareil();
}
aller('./');
