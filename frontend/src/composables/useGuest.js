import api from '../api/client.js'

function emptyGuestStats() {
  return {
    all_guests: 0,
    count_invitation_prepared: 0,
    count_invitation_delivered: 0,
    count_confirmed_attendance: 0,
    count_children: 0,
  }
}

export function useGuest() {
  async function searchAddresses(query) {
    const { data } = await api.get('/addresses/search', {
      params: { q: query ?? null },
    })

    return data ?? []
  }

  async function searchPolishAddresses(query) {
    const { data } = await api.get('/addresses/autocomplete', {
      params: { q: query },
    })

    return data ?? []
  }

  async function fetchGuestsList() {
    const { data } = await api.get('/guests/list')

    return data ?? []
  }

  async function addressesTable({ first = 0, rowsPerPage = 10, searchValue = null } = {}) {
    const { data } = await api.get('/guests/address-table', {
      params: { first, rowsPerPage, searchValue },
    })

    return {
      data: data?.data ?? [],
      total: data?.total ?? 0,
      guestStats: data?.guest_stats ?? emptyGuestStats(),
    }
  }

  async function guestsTable({ first = 0, rowsPerPage = 10, searchValue = null  } = {}) {
    const { data } = await api.get('/guests/guest-table', {
      params: { first, rowsPerPage, searchValue },
    })

    return {
      data: data?.data ?? [],
      total: data?.total ?? 0,
      guestStats: data?.guest_stats ?? emptyGuestStats(),
    }
  }

  async function switchGuestToggle(guestId, toggleName, toggleValue) {
    const { data } = await api.patch(`/guests/${guestId}/switch-toggle`, {
      toggle_name: toggleName,
      value: toggleValue,
    })

    return data
  }

  return { searchAddresses, searchPolishAddresses, fetchGuestsList, addressesTable, guestsTable, switchGuestToggle }
}
