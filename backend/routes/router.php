<?php

declare(strict_types=1);

use Helpers\Response;

// ---------------------------------------------------------------
//  routes/router.php
//  Pattern : METHOD /api/resource[/:id][/:action]
// ---------------------------------------------------------------

$method = $_SERVER['REQUEST_METHOD'];
$uri    = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$uri    = parse_url($uri, PHP_URL_PATH);


$uri = '/' . trim($uri ?? '/', '/');

// Retirer le préfixe /api si présent
$uri = preg_replace('#^/api#', '', $uri) ?: '/';

// Décomposer en segments
$segments = array_values(array_filter(explode('/', $uri)));
$resource = $segments[0] ?? '';
$id       = isset($segments[1]) && is_numeric($segments[1]) ? (int)$segments[1] : null;
$action   = $id ? ($segments[2] ?? null) : ($segments[1] ?? null);

// Corps JSON de la requête
$body = [];
$raw  = file_get_contents('php://input');
if ($raw) {
    $decoded = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE) $body = $decoded;
}

// ---------------------------------------------------------------
//  Table de routage
// ---------------------------------------------------------------
$routes = [
    // Auth — GET pour /me, POST pour login/register/logout
    'auth' => [
        'GET'    => fn() => (new Controllers\AuthController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\AuthController)->dispatch($method, $id, $action, $body),
    ],

    // Contacts
    'contacts' => [
        'GET'    => fn() => (new Controllers\ContactController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\ContactController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\ContactController)->dispatch($method, $id, $action, $body),
        'PATCH'  => fn() => (new Controllers\ContactController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\ContactController)->dispatch($method, $id, $action, $body),
    ],

    // Documents (devis, factures, BC, BL, avoirs)
    'documents' => [
        'GET'    => fn() => (new Controllers\DocumentController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\DocumentController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\DocumentController)->dispatch($method, $id, $action, $body),
        'PATCH'  => fn() => (new Controllers\DocumentController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\DocumentController)->dispatch($method, $id, $action, $body),
    ],

    // Produits
    'produits' => [
        'GET'    => fn() => (new Controllers\ProduitController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\ProduitController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\ProduitController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\ProduitController)->dispatch($method, $id, $action, $body),
    ],

    // Échanges CRM
    'echanges' => [
        'GET'    => fn() => (new Controllers\EchangeController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\EchangeController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\EchangeController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\EchangeController)->dispatch($method, $id, $action, $body),
    ],

    // Paiements
    'paiements' => [
        'GET'    => fn() => (new Controllers\PaiementController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\PaiementController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\PaiementController)->dispatch($method, $id, $action, $body),
    ],

    // Alertes
    'alertes' => [
        'GET'    => fn() => (new Controllers\AlerteController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\AlerteController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\AlerteController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\AlerteController)->dispatch($method, $id, $action, $body),
    ],

    // Dashboard
    'dashboard' => [
        'GET'    => fn() => (new Controllers\DashboardController)->dispatch($method, $id, $action, $body),
    ],

    // Paramètres utilisateur
    'parametres' => [
        'GET'    => fn() => (new Controllers\ParamController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\ParamController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\ParamController)->dispatch($method, $id, $action, $body),
    ],

    'categories-produit' => [
        'GET'    => fn() => (new Controllers\CategorieProduitController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\CategorieProduitController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\CategorieProduitController)->dispatch($method, $id, $action, $body),
    ],

    'interlocuteurs' => [
        'POST'   => fn() => (new Controllers\InterlocuteurController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\InterlocuteurController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\InterlocuteurController)->dispatch($method, $id, $action, $body),
    ],

    // Gestion équipe (admin)
    'equipe' => [
        'GET'    => fn() => (new Controllers\EquipeController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\EquipeController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\EquipeController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\EquipeController)->dispatch($method, $id, $action, $body),
    ],

    // Rapports journaliers
    'rapports' => [
        'GET'    => fn() => (new Controllers\RapportController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\RapportController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\RapportController)->dispatch($method, $id, $action, $body),
    ],

    // Credentials
    'credentials' => [
        'GET'    => fn() => (new Controllers\CredentialController)->dispatch($method, $id, $action, $body),
        'POST'   => fn() => (new Controllers\CredentialController)->dispatch($method, $id, $action, $body),
        'PUT'    => fn() => (new Controllers\CredentialController)->dispatch($method, $id, $action, $body),
        'DELETE' => fn() => (new Controllers\CredentialController)->dispatch($method, $id, $action, $body),
    ],
];

if (!$resource) {
    Response::json(['api' => 'HubSpot API', 'version' => '1.0']);
    exit;
}

if (!isset($routes[$resource])) {
    Response::error("Route /{$resource} introuvable.", 404);
}

if (!isset($routes[$resource][$method])) {
    Response::error("Méthode {$method} non autorisée sur /{$resource}.", 405);
}

($routes[$resource][$method])();
