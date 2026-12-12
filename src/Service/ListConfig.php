<?php

namespace App\Service;

/**
 * Allow-listed query parameters for each resource that has a list endpoint.
 * Anything not listed here is ignored, so clients cannot inject arbitrary DQL.
 */
final class ListConfig
{
    public static function users(): array
    {
        return [
            'filters' => [
                'id' => ['field' => 'e.id', 'type' => 'int'],
                'email' => ['field' => 'e.email'],
                'email_like' => ['field' => 'e.email', 'operator' => 'like'],
                'username' => ['field' => 'e.username'],
                'username_like' => ['field' => 'e.username', 'operator' => 'like'],
                'active' => ['field' => 'e.active', 'type' => 'bool'],
                'notes_like' => ['field' => 'e.notes', 'operator' => 'like'],
            ],
            'sorts' => [
                'id' => 'e.id',
                'email' => 'e.email',
                'username' => 'e.username',
                'active' => 'e.active',
            ],
            'defaultSort' => 'e.id',
        ];
    }

    public static function categories(): array
    {
        return [
            'filters' => [
                'id' => ['field' => 'e.id', 'type' => 'int'],
                'user' => ['field' => 'e.user', 'type' => 'int'],
                'name' => ['field' => 'e.name'],
                'name_like' => ['field' => 'e.name', 'operator' => 'like'],
                'notes_like' => ['field' => 'e.notes', 'operator' => 'like'],
            ],
            'sorts' => [
                'id' => 'e.id',
                'name' => 'e.name',
                'notes' => 'e.notes',
            ],
            'defaultSort' => 'e.id',
        ];
    }

    public static function expenses(): array
    {
        return [
            'filters' => [
                'id' => ['field' => 'e.id', 'type' => 'int'],
                'user' => ['field' => 'e.user', 'type' => 'int'],
                'category' => ['field' => 'e.category', 'type' => 'int'],
                'qty' => ['field' => 'e.qty', 'type' => 'int'],
                'qty_min' => ['field' => 'e.qty', 'operator' => 'gte', 'type' => 'int'],
                'qty_max' => ['field' => 'e.qty', 'operator' => 'lte', 'type' => 'int'],
                'date_from' => ['field' => 'e.date_time', 'operator' => 'gte', 'type' => 'datetime'],
                'date_to' => ['field' => 'e.date_time', 'operator' => 'lte', 'type' => 'datetime'],
                'notes_like' => ['field' => 'e.notes', 'operator' => 'like'],
            ],
            'sorts' => [
                'id' => 'e.id',
                'user' => 'e.user',
                'category' => 'e.category',
                'qty' => 'e.qty',
                'date_time' => 'e.date_time',
                'notes' => 'e.notes',
            ],
            'defaultSort' => 'e.id',
        ];
    }
}
