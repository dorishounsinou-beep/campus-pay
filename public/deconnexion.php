<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;

Auth::logout();

session_start();
flash('info', 'Vous avez été déconnecté. À bientôt !');
redirect('index.php');
