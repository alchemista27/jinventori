<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function ($routes) {
    // Public Auth Routes
    $routes->post('auth/login', 'AuthController::login');
    $routes->post('auth/logout', 'AuthController::logout');

    // Protected Routes (all authenticated roles)
    $routes->group('', ['filter' => 'jwt_auth'], static function ($routes) {
        $routes->get('auth/me', 'AuthController::me');

        // Deliveries readable by all roles (supir scoped to own assignments in controller)
        $routes->get('deliveries', 'DeliveryController::index');
        $routes->get('deliveries/(:num)', 'DeliveryController::show/$1');
        $routes->get('deliveries/(:num)/proof', 'DeliveryController::proof/$1');

        // Driver-only Delivery Actions
        $routes->group('', ['filter' => 'role:supir'], static function ($routes) {
            $routes->post('deliveries/(:num)/load', 'DeliveryController::load/$1');
            $routes->post('deliveries/(:num)/depart', 'DeliveryController::depart/$1');
            $routes->post('deliveries/(:num)/deliver', 'DeliveryController::deliver/$1');
        });

        // Admin & Warehouse (Gudang) Routes
        $routes->group('', ['filter' => 'role:admin,gudang'], static function ($routes) {
            $routes->get('dashboard/summary', 'DashboardController::summary');

            // Products & Categories
            $routes->get('products', 'ProductController::index');
            $routes->get('products/(:num)', 'ProductController::show/$1');
            $routes->post('products', 'ProductController::create');
            $routes->put('products/(:num)', 'ProductController::update/$1');
            $routes->delete('products/(:num)', 'ProductController::delete/$1');

            $routes->get('categories', 'CategoryController::index');
            $routes->post('categories', 'CategoryController::create');
            $routes->put('categories/(:num)', 'CategoryController::update/$1');
            $routes->delete('categories/(:num)', 'CategoryController::delete/$1');

            // Customers
            $routes->get('customers', 'CustomerController::index');
            $routes->get('customers/(:num)', 'CustomerController::show/$1');
            $routes->post('customers', 'CustomerController::create');
            $routes->put('customers/(:num)', 'CustomerController::update/$1');
            $routes->delete('customers/(:num)', 'CustomerController::delete/$1');

            // Drivers (Read & Assign for Gudang, CUD restricted to Admin below)
            $routes->get('drivers', 'DriverController::index');
            $routes->get('drivers/(:num)', 'DriverController::show/$1');

            // Inventory & Stock Logs
            $routes->get('inventory', 'InventoryController::index');
            $routes->post('inventory/adjust', 'InventoryController::adjust');
            $routes->get('inventory/logs', 'InventoryController::logs');

            // Delivery Management
            $routes->post('deliveries', 'DeliveryController::create');
            $routes->put('deliveries/(:num)', 'DeliveryController::update/$1');
            $routes->post('deliveries/(:num)/cancel', 'DeliveryController::cancel/$1');
        });

        // Admin Only Routes
        $routes->group('', ['filter' => 'role:admin'], static function ($routes) {
            $routes->post('drivers', 'DriverController::create');
            $routes->put('drivers/(:num)', 'DriverController::update/$1');
            $routes->delete('drivers/(:num)', 'DriverController::delete/$1');

            $routes->get('users', 'UserController::index');
            $routes->post('users', 'UserController::create');
            $routes->put('users/(:num)', 'UserController::update/$1');
            $routes->delete('users/(:num)', 'UserController::delete/$1');
        });
    });
});
