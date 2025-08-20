<?php
// hash_password.php

require 'vendor/autoload.php';

use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use App\Entity\User;

// Création d’un user dummy pour passer à hasher
$user = new User();

// Configuration du hasher (par défaut, algorithm auto)
$factory = new PasswordHasherFactory([
    User::class => ['algorithm' => 'auto'],
]);

$hasher = new UserPasswordHasher($factory);

$plainPassword = 'medecinmedecin';

// Hashage
$hashedPassword = $hasher->hashPassword($user, $plainPassword);

echo "Mot de passe clair : $plainPassword\n";
echo "Mot de passe hashé : $hashedPassword\n";
