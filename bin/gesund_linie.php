<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Saugroboter (Valetudo)',
    'bibliothek' => 'html/robo_lib.php',
    'lage' => 'ro_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('robo.json' => '.backup.json'),
    'vorher' => function () { ro_config_erzeugen_erlauben(false); },
);
