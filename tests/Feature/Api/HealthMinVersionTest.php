<?php

it('health informa la versión mínima de la app (null por defecto)', function () {
    config()->set('services.mobile.min_app_version', null);
    $this->getJson('/api/health')->assertOk()
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.min_app_version', null);
});

it('health devuelve la versión mínima configurada', function () {
    config()->set('services.mobile.min_app_version', '2.1.0');
    $this->getJson('/api/health')->assertOk()->assertJsonPath('data.min_app_version', '2.1.0');
});
