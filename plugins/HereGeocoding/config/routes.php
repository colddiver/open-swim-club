<?php

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return static function (RouteBuilder $routes) {
    $routes->plugin(
        'HereGeocoding',
        ['path' => '/here-geocoding'],
        function (RouteBuilder $builder) {
            // AJAX geocoder endpoints — used by the autocomplete element
            $builder->get(
                '/locations/autocomplete',
                ['controller' => 'Locations', 'action' => 'autocomplete']
            );
            $builder->post(
                '/locations/save',
                ['controller' => 'Locations', 'action' => 'save']
            );
            $builder->post(
                '/locations/save-manual',
                ['controller' => 'Locations', 'action' => 'saveManual']
            );

            $builder->fallbacks(DashedRoute::class);
        }
    );
};
