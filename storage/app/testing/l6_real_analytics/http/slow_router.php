<?php

// Serveur local volontairement lent : simule un timeout reseau, sans secret.
sleep(3);
header('Content-Type: application/json');
echo json_encode(['slow' => true]);
