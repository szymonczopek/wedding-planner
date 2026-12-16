<?php

namespace App\Http\Controllers;

use App\Enums\GuestToggleField;
use App\Http\Requests\Guest\CreateGuestFormRequest;
use App\Http\Requests\Guest\ListGuestsFormRequest;
use App\Http\Requests\Guest\SwitchGuestToggleFormRequest;
use App\Http\Requests\Guest\UpdateGuestFormRequest;
use App\Models\Guest;
use App\Services\Guest\GuestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Guest', description: 'Operacje na gościach')]
class GuestController extends Controller
{
    private GuestService $guestService;

    public function __construct(GuestService $guestService)
    {
        $this->guestService = $guestService;
    }

    #[OA\Get(
        path: '/api/guests/list',
        summary: 'Lista gości wesela',
        security: [['sanctum' => []]],
        tags: ['Guest'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lista gości',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        properties: [
                            new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                            new OA\Property(property: 'name', type: 'string'),
                            new OA\Property(property: 'surname', type: 'string'),
                        ],
                    ),
                ),
            ),
            new OA\Response(response: 401, description: 'Brak autoryzacji'),
            new OA\Response(response: 403, description: 'Brak dostępu do wesela'),
            new OA\Response(response: 422, description: 'Błąd walidacji'),
        ],
    )]
    public function list(): JsonResponse
    {
        return response()->json($this->guestService->getGuestsForWedding());
    }

    #[OA\Get(
        path: '/api/guests/address-table',
        summary: 'Tabela adresów z gośćmi wesela',
        security: [['sanctum' => []]],
        tags: ['Guest'],
        parameters: [
            new OA\Parameter(
                name: 'first',
                description: 'Liczba adresów do pominięcia',
                in: 'query',
                schema: new OA\Schema(type: 'integer', default: 0, minimum: 0),
            ),
            new OA\Parameter(
                name: 'rowsPerPage',
                description: 'Liczba adresów na stronę',
                in: 'query',
                schema: new OA\Schema(type: 'integer', default: 15, maximum: 100, minimum: 1),
            ),
            new OA\Parameter(
                name: 'searchValue',
                description: 'Wartość szukana',
                in: 'query',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Strona adresów wraz z gośćmi',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
                        new OA\Property(property: 'total', type: 'integer', example: 42),
                        new OA\Property(
                            property: 'guest_stats',
                            properties: [
                                new OA\Property(property: 'all_guests', type: 'integer', example: 42),
                                new OA\Property(property: 'count_invitation_prepared', type: 'integer', example: 30),
                                new OA\Property(property: 'count_invitation_delivered', type: 'integer', example: 20),
                                new OA\Property(property: 'count_confirmed_attendance', type: 'integer', example: 18),
                            ],
                            type: 'object',
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Brak autoryzacji'),
            new OA\Response(response: 403, description: 'Brak dostępu do wesela'),
            new OA\Response(response: 422, description: 'Błąd walidacji'),
        ],
    )]
    public function addressTable(ListGuestsFormRequest $request): JsonResponse
    {
        return response()->json($this->guestService->addressTable($request));
    }

    #[OA\Get(
        path: '/api/guests/guest-table',
        summary: 'Tabela gości wesela',
        security: [['sanctum' => []]],
        tags: ['Guest'],
        parameters: [
            new OA\Parameter(
                name: 'first',
                description: 'Liczba gości do pominięcia',
                in: 'query',
                schema: new OA\Schema(type: 'integer', default: 0, minimum: 0),
            ),
            new OA\Parameter(
                name: 'rowsPerPage',
                description: 'Liczba gości na stronę',
                in: 'query',
                schema: new OA\Schema(type: 'integer', default: 15, maximum: 100, minimum: 1),
            ),
            new OA\Parameter(
                name: 'searchValue',
                description: 'Wartość szukana',
                in: 'query',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Strona gości wraz z adresami',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
                        new OA\Property(property: 'total', type: 'integer', example: 42),
                        new OA\Property(
                            property: 'guest_stats',
                            properties: [
                                new OA\Property(property: 'all_guests', type: 'integer', example: 42),
                                new OA\Property(property: 'count_invitation_prepared', type: 'integer', example: 30),
                                new OA\Property(property: 'count_invitation_delivered', type: 'integer', example: 20),
                                new OA\Property(property: 'count_confirmed_attendance', type: 'integer', example: 18),
                            ],
                            type: 'object',
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Brak autoryzacji'),
            new OA\Response(response: 403, description: 'Brak dostępu do wesela'),
            new OA\Response(response: 422, description: 'Błąd walidacji'),
        ],
    )]
    public function guestTable(ListGuestsFormRequest $request): JsonResponse
    {
        return response()->json($this->guestService->guestsTable($request));
    }

    /**
     * @throws \Throwable
     */
    #[OA\Post(
        path: '/api/guests/',
        summary: 'Dodaj gościa',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: [
                    'name',
                    'surname',
                    'acquaintance_type',
                    'child',
                    'invitation_prepared',
                    'invitation_delivered',
                    'confirmed_attendance',
                    'diet',
                    'wedding_id',
                ],
                properties: [
                    new OA\Property(
                        property: 'address_id',
                        description: 'ID istniejącego adresu. Jeśli podano, dane adresowe nie są wymagane.',
                        type: 'string',
                        format: 'uuid',
                        example: '9d1f2c3b-4a5e-6f70-8a9b-0c1d2e3f4a5b',
                    ),
                    new OA\Property(
                        property: 'address',
                        description: 'Dane adresowe. Wymagane tylko gdy nie podano address_id.',
                        properties: [
                            new OA\Property(
                                property: 'street',
                                type: 'string',
                                example: 'Kwiatowa',
                            ),
                            new OA\Property(
                                property: 'house_number',
                                type: 'string',
                                example: '12',
                            ),
                            new OA\Property(
                                property: 'local_number',
                                type: 'string',
                                example: '3',
                                nullable: true,
                            ),
                            new OA\Property(
                                property: 'city',
                                type: 'string',
                                example: 'Warszawa',
                            ),
                            new OA\Property(
                                property: 'district',
                                type: 'string',
                                example: 'Warszawa',
                                nullable: true,
                            ),
                            new OA\Property(
                                property: 'postal_code',
                                type: 'string',
                                example: '00-001',
                            ),
                            new OA\Property(
                                property: 'country',
                                type: 'string',
                                example: 'Polska',
                            ),
                        ],
                        type: 'object',
                    ),
                    new OA\Property(
                        property: 'name',
                        type: 'string',
                        example: 'Anna',
                    ),
                    new OA\Property(
                        property: 'surname',
                        type: 'string',
                        example: 'Kowalska',
                    ),
                    new OA\Property(
                        property: 'acquaintance_type',
                        description: 'Rodzaj znajomości',
                        type: 'string',
                        example: 'close_friend',
                        enum: [
                            'witness',
                            'close_family',
                            'distant_family',
                            'close_friend',
                            'distant_friend',
                            'neighbor',
                            'plus_one',
                        ],
                    ),
                    new OA\Property(
                        property: 'child',
                        type: 'boolean',
                        example: false,
                    ),
                    new OA\Property(
                        property: 'groom_guest',
                        description: 'Gość pana młodego (true), gość panny młodej (false) lub gość wspólny (null)',
                        type: 'boolean',
                        example: true,
                        nullable: true,
                    ),
                    new OA\Property(
                        property: 'invitation_prepared',
                        type: 'boolean',
                        example: false,
                    ),
                    new OA\Property(
                        property: 'invitation_delivered',
                        type: 'boolean',
                        example: false,
                    ),
                    new OA\Property(
                        property: 'confirmed_attendance',
                        type: 'boolean',
                        example: false,
                    ),
                    new OA\Property(
                        property: 'diet',
                        type: 'string',
                        example: 'vegetarian',
                        enum: [
                            'vegetarian',
                            'vegan',
                            'keto',
                            'light',
                            'gluten_free',
                            'lactose_free',
                            'nut_free',
                            'fish_and_seafood_free',
                            'halal',
                            'kosher',
                            'kids_menu',
                        ],
                    ),
                    new OA\Property(
                        property: 'wedding_id',
                        description: 'ID wesela',
                        type: 'string',
                        format: 'uuid',
                        example: '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d',
                    ),
                    new OA\Property(
                        property: 'main_guest_id',
                        description: 'ID głównego gościa, do którego przypisana jest osoba towarzysząca',
                        type: 'string',
                        format: 'uuid',
                        example: '2b3c4d5e-6f7a-8b9c-0d1e-2f3a4b5c6d7e',
                    ),
                ],
            ),
        ),
        tags: ['Guest'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Pomyślnie utworzono gościa',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'string', format: 'uuid', example: '3c4d5e6f-7a8b-9c0d-1e2f-3a4b5c6d7e8f'),
                        new OA\Property(property: 'wedding_id', type: 'string', format: 'uuid', example: '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d'),
                        new OA\Property(property: 'name', type: 'string', example: 'Anna'),
                        new OA\Property(property: 'surname', type: 'string', example: 'Kowalska'),
                        new OA\Property(property: 'acquaintance_type', type: 'string', example: 'close_friend'),
                        new OA\Property(property: 'child', type: 'boolean', example: false),
                        new OA\Property(property: 'groom_guest', type: 'boolean', example: true, nullable: true),
                        new OA\Property(property: 'diet', type: 'string', example: 'vegetarian'),
                        new OA\Property(property: 'table_position_x', type: 'number', format: 'float', example: 100.5),
                        new OA\Property(property: 'table_position_y', type: 'number', format: 'float', example: 200.5),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Brak autoryzacji'),
            new OA\Response(
                response: 422,
                description: 'Błąd walidacji',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Wypełnij to pole'),
                        new OA\Property(
                            property: 'errors',
                            type: 'object',
                            example: ['name' => ['Wypełnij to pole']],
                        ),
                    ],
                ),
            ),
        ],
    )]
    public function create(CreateGuestFormRequest $request): JsonResponse
    {
        return response()->json($this->guestService->createGuest($request), 201);
    }

    #[OA\Patch(
        path: '/api/guests/{guest}',
        summary: 'Zaktualizuj gościa',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'address_id', type: 'string', format: 'uuid', nullable: true),
                    new OA\Property(property: 'address', type: 'object', nullable: true),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'surname', type: 'string'),
                    new OA\Property(property: 'acquaintance_type', type: 'string'),
                    new OA\Property(property: 'child', type: 'boolean'),
                    new OA\Property(property: 'groom_guest', type: 'boolean', nullable: true),
                    new OA\Property(property: 'diet', type: 'string'),
                    new OA\Property(property: 'main_guest_id', type: 'string', format: 'uuid', nullable: true),
                ],
            ),
        ),
        tags: ['Guest'],
        parameters: [
            new OA\Parameter(name: 'guest', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Zaktualizowano gościa'),
            new OA\Response(response: 401, description: 'Brak autoryzacji'),
            new OA\Response(response: 403, description: 'Brak dostępu do wesela'),
            new OA\Response(response: 422, description: 'Błąd walidacji'),
        ],
    )]
    public function update(UpdateGuestFormRequest $request, Guest $guest): JsonResponse
    {
        Gate::authorize('update', $guest);

        return response()->json($this->guestService->updateGuest($guest, $request));
    }

    #[OA\Patch(
        path: '/api/guests/switch-toggle/{guest}',
        summary: 'Przełącz flagę gościa',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['toggle_name', 'value'],
                properties: [
                    new OA\Property(
                        property: 'toggle_name',
                        type: 'string',
                        enum: [
                            'invitation_prepared',
                            'invitation_delivered',
                            'confirmed_attendance',
                        ],
                    ),
                    new OA\Property(property: 'value', type: 'boolean'),
                ],
            ),
        ),
        tags: ['Guest'],
        parameters: [
            new OA\Parameter(name: 'guest', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Zaktualizowano flagę gościa',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                        new OA\Property(property: 'invitation_prepared', type: 'boolean'),
                        new OA\Property(property: 'invitation_delivered', type: 'boolean'),
                        new OA\Property(property: 'confirmed_attendance', type: 'boolean'),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Brak autoryzacji'),
            new OA\Response(response: 403, description: 'Brak dostępu do wesela'),
            new OA\Response(response: 404, description: 'Nie znaleziono gościa'),
            new OA\Response(response: 422, description: 'Błąd walidacji'),
        ],
    )]
    public function switchToggle(SwitchGuestToggleFormRequest $request, Guest $guest): JsonResponse
    {
        Gate::authorize('update', $guest);

        $data = $request->validated();

        $guest = $this->guestService->switchGuestToggle(
            $guest,
            GuestToggleField::from($data['toggle_name']),
            (bool) $data['value'],
        );

        return response()->json($guest);
    }
}
