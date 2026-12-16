<?php

namespace App\DTO\Guest;

class GuestStatsDTO
{
    public function __construct(
        public int $all_guests,
        public int $count_invitation_prepared,
        public int $count_invitation_delivered,
        public int $count_confirmed_attendance,
        public int $count_children,
    ) {}

    public static function fromRow(?object $row): self
    {
        return new self(
            all_guests: (int) ($row->all_guests ?? 0),
            count_invitation_prepared: (int) ($row->count_invitation_prepared ?? 0),
            count_invitation_delivered: (int) ($row->count_invitation_delivered ?? 0),
            count_confirmed_attendance: (int) ($row->count_confirmed_attendance ?? 0),
            count_children: (int) ($row->count_children ?? 0),
        );
    }
}
