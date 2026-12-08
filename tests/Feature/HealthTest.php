<?php

test('ping returns ok', function () {
    $this->getJson('/api/ping')
        ->assertOk()
        ->assertJson(['status' => 'ok']);
});

test('unknown api route returns json 404', function () {
    $this->getJson('/api/nope')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});
