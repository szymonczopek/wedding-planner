<?php

namespace App\Enums;

enum GuestToggleField: string
{
    case INVITATION_PREPARED = 'invitation_prepared';
    case INVITATION_DELIVERED = 'invitation_delivered';
    case CONFIRMED_ATTENDANCE = 'confirmed_attendance';
}
