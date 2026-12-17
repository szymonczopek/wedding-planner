<script setup>
import {computed, onMounted, reactive, ref, watch, onBeforeUnmount} from 'vue'
import Button from 'primevue/button'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Paginator from 'primevue/paginator'
import Tag from 'primevue/tag'
import ToggleSwitch from 'primevue/toggleswitch'
import GuestForm from '../../components/forms/GuestForm.vue'
import InputText from 'primevue/inputtext';
import {getErrorMessage} from '../../api/errors.js'
import {
  acquaintanceTypes,
  acquaintanceTypeSeverities,
  isGroomGuestTypeSeverities,
  diets,
  dietSeverities,
  optionLabel,
} from '../../constants/guests.js'
import {useGuest} from '../../composables/useGuest.js'
import Card from "primevue/card";

const {addressesTable, guestsTable, switchGuestToggle} = useGuest()

const isAddGuestFormOpen = ref(false)
const isEditGuestFormOpen = ref(false)
const tableData = ref([])
const expandedRowGroups = ref([])
const groupByAddress = ref(true)
const selectedGuest = ref(null)
const searchValue = ref('');
const pendingGuestIds = reactive(new Set())
const toggleError = ref('')
const loadError = ref('')
const guestStats = ref({});
let debounceTimer = null;

const addressPagination = reactive({first: 0, rowsPerPage: 10, total: 0})
const guestPagination = reactive({first: 0, rowsPerPage: 10, total: 0})

const pagination = computed(() =>
  groupByAddress.value ? addressPagination : guestPagination,
)

function formatAddress(address, joinCounters) {
  const parts = []

  if (address.street) {
    const localNumber = address.local_number ? `/${address.local_number}` : ''

    parts.push(`${[address.street, address.house_number].filter(Boolean).join(' ')}${localNumber}`)
    parts.push([address.postal_code, address.city].filter(Boolean).join(' '))
  } else {
    parts.push([address.city, address.house_number].filter(Boolean).join(' '))
    parts.push(address.postal_code)
  }

  if(address.district) parts.push('powiat ' + address.district)

  let counter = ''

  if(joinCounters) {
    const pluralOrSingle = address.guests.length === 1 ? 'gość' : 'gości'
    counter = ' (' + address.guests.length + pluralOrSingle + ')'
  }

  return parts.filter(Boolean).join(', ') + counter
}

function guestFullName(guest) {
  return [guest.surname, guest.name].filter(Boolean).join(' ')
}

function flattenAddresses(addresses) {
  return addresses.flatMap((address) => {
    const flatAddress = formatAddress(address, true)

    return (address.guests ?? []).flatMap((guest) => {
      const fullName = guestFullName(guest)
      const mainSortName = [fullName, guest.id].join('\u0000')
      const mainRow = {
        ...guest,
        address_id: address.id,
        guest_address: address,
        flat_address: flatAddress,
        full_name: fullName,
        is_companion: false,
        sort_name: mainSortName,
        group_sort_key: [flatAddress, address.id, mainSortName].join('\u0000'),
      }

      const companion = Array.isArray(guest.companion)
        ? guest.companion[0] ?? null
        : guest.companion

      if (!companion) {
        return [mainRow]
      }

      const companionSortName = `${mainSortName}\uffff`

      return [
        mainRow,
        {
          ...companion,
          address_id: address.id,
          flat_address: flatAddress,
          full_name: guestFullName(companion),
          is_companion: true,
          main_guest: {id: guest.id, name: guest.name, surname: guest.surname},
          main_guest_name: fullName,
          sort_name: companionSortName,
          group_sort_key: [flatAddress, address.id, companionSortName].join('\u0000'),
        },
      ]
    })
  })
}

function flattenGuests(guestsList) {
  return guestsList.flatMap((guest) => {
    const flatAddress = guest.address ? formatAddress(guest.address, false) : ''
    const fullName = guestFullName(guest)
    const mainRow = {
      ...guest,
      address_id: guest.address_id ?? guest.address?.id ?? null,
      flat_address: flatAddress,
      full_name: fullName,
      is_companion: false,
    }

    const companion = Array.isArray(guest.companion)
      ? guest.companion[0] ?? null
      : guest.companion

    if (!companion) {
      return [mainRow]
    }

    return [
      mainRow,
      {
        ...companion,
        address_id: mainRow.address_id,
        flat_address: flatAddress,
        full_name: guestFullName(companion),
        is_companion: true,
        main_guest: {id: guest.id, name: guest.name, surname: guest.surname},
        main_guest_name: fullName,
      },
    ]
  })
}

const guestRows = computed(() =>
  groupByAddress.value
    ? flattenAddresses(tableData.value)
    : flattenGuests(tableData.value),
)

function boolLabel(value) {
  return value ? 'Tak' : 'Nie'
}

function isGroomGuestLabel(value) {
  if (value === true) {
    return 'Pan Młody'
  }

  if (value === false) {
    return 'Panna Młoda'
  }

  return 'Wspólny'
}

let requestToken = 0

async function loadGuests() {
  const token = ++requestToken
  const state = pagination.value
  const params = {first: state.first, rowsPerPage: state.rowsPerPage, searchValue: searchValue.value}

  try {
    const response = groupByAddress.value
      ? await addressesTable(params)
      : await guestsTable(params)

    if (token !== requestToken) {
      return
    }

    tableData.value = response.data
    state.total = response.total
    guestStats.value = response.guestStats
    loadError.value = ''
  } catch (e) {
    if (token !== requestToken) {
      return
    }

    tableData.value = []
    state.total = 0
    loadError.value = getErrorMessage(e)
  }

  expandedRowGroups.value = groupByAddress.value
    ? tableData.value
      .filter((address) => address.guests?.length)
      .map((address) => address.id)
    : []
}

function onPageChange(event) {
  const state = pagination.value

  state.first = event.first
  state.rowsPerPage = event.rows
  loadGuests()
}

function onGroupChange(value) {
  groupByAddress.value = value
  loadGuests()
}

async function toggleChange(guestId, toggleName, toggleValue) {
  if (pendingGuestIds.has(guestId)) {
    return
  }

  pendingGuestIds.add(guestId)
  toggleError.value = ''

  try {
    await switchGuestToggle(guestId, toggleName, toggleValue)

    await loadGuests()
  } catch (e) {
    toggleError.value = getErrorMessage(e)
  } finally {
    pendingGuestIds.delete(guestId)
  }
}

function onCreated() {
  pagination.value.first = 0
  loadGuests()
}

async function onUpdated() {
  selectedGuest.value = null
  await loadGuests()
}

function openEditGuest(event) {
  const guest = event?.data

  if (!guest?.id) {
    return
  }

  selectedGuest.value = guest
  isEditGuestFormOpen.value = true
}

watch(searchValue, () => {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => {
    pagination.value.first = 0
    loadGuests()
  }, 300)
})

onBeforeUnmount(() => clearTimeout(debounceTimer))

onMounted(loadGuests)
</script>

<template>
  <div>
    <div class="flex items-center justify-between">
      <div class="flex">
        <Card class="counter">
          <template #content>Wszyscy goście: {{guestStats.all_guests}}</template>
        </Card>
        <Card class="counter">
          <template #content>Zaproszenia przygotowane: {{guestStats.count_invitation_prepared}}</template>
        </Card>
        <Card class="counter">
          <template #content>Zaproszenia wysłane: {{guestStats.count_invitation_delivered}}</template>
        </Card>
        <Card class="counter">
          <template #content>Potwierdzono: {{guestStats.count_confirmed_attendance}}</template>
        </Card>
        <Card class="counter">
          <template #content>Dzieci: {{guestStats.count_children}}</template>
        </Card>
      </div>
      <Button label="Dodaj gościa" @click="isAddGuestFormOpen = true"/>
    </div>

    <GuestForm v-model:visible="isAddGuestFormOpen" @created="onCreated"/>
    <GuestForm
        v-model:visible="isEditGuestFormOpen"
        :guest="selectedGuest"
        @updated="onUpdated"
    />

    <div class="mt-6 table">
      <p v-if="toggleError || loadError" class="load-error">
        {{ toggleError || loadError }}
      </p>
      <div class="flex justify-between m-5">
        <div class="flex items-center gap-2">
          <ToggleSwitch
              v-model="groupByAddress"
              inputId="group-by-address"
              @update:model-value="onGroupChange"
          />
          <label for="group-by-address">Grupuj po adresach</label>
        </div>
        <InputText type="text" v-model="searchValue" placeholder="Wyszukaj" maxlength="100"/>
      </div>
      <DataTable
          :value="guestRows"
          class="guest-table"
          dataKey="id"
          :rowGroupMode="groupByAddress ? 'subheader' : null"
          :groupRowsBy="groupByAddress ? 'address_id' : null"
          v-model:expandedRowGroups="expandedRowGroups"
          :expandableRowGroups="groupByAddress"
          row-hover
          :rowClass="(data) => data.is_companion ? 'guest-row cursor-pointer companion-row' : 'guest-row cursor-pointer'"
          @row-click="openEditGuest"
     >
        <Column header="Gość">
          <template #body="{data}">
            <div class="guest-name">
              <span>{{ data.full_name }}</span>
              <span
                  v-if="data.is_companion"
                  class="companion-label"
              >Osoba Towarzysząca {{data.main_guest_name}}</span>
            </div>
          </template>
        </Column>
        <Column
            v-if="!groupByAddress"
            field="flat_address"
            header="Adres"
            style="text-align: center"
        />
        <Column header="Znajomość">
          <template #body="{data}">
            <Tag
                :value="optionLabel(acquaintanceTypes, data.acquaintance_type)"
                :severity="acquaintanceTypeSeverities[data.acquaintance_type]"
            />
          </template>
        </Column>
        <Column header="Dieta">
          <template #body="{data}">
            <Tag
                :value="optionLabel(diets, data.diet)"
                :severity="dietSeverities[data.diet]"
            />
          </template>
        </Column>
        <Column header="Dziecko">
          <template #body="{data}">
            <Tag
                :value="boolLabel(data.child)"
                :severity="data.child ? 'success' : 'secondary'"
            />
          </template>
        </Column>
        <Column header="Strona">
          <template #body="{data}">
            <Tag
                :value="isGroomGuestLabel(data.groom_guest)"
                :severity="isGroomGuestTypeSeverities[data.groom_guest]"
            />
          </template>
        </Column>
        <Column header="Zaproszenie przygotowane">
          <template #body="{ data }">
            <div class="switch-center">
              <ToggleSwitch
                :model-value="data.invitation_prepared"
                :input-id="`invitation_prepared_${data.id}`"
                :disabled="pendingGuestIds.has(data.id)"
                @update:model-value="(value) => toggleChange(data.id, 'invitation_prepared', value)"
              />
            </div>
          </template>
        </Column>
        <Column header="Zaproszenie wysłane">
          <template #body="{data}">
            <div class="switch-center">
              <ToggleSwitch
                  :model-value="data.invitation_delivered"
                  :input-id="`invitation_delivered_${data.id}`"
                  :disabled="pendingGuestIds.has(data.id)"
                  @update:model-value="(value) => toggleChange(data.id, 'invitation_delivered', value)"
              />
            </div>
          </template>
        </Column>
        <Column header="Potwierdzono">
          <template #body="{data}">
            <div class="switch-center">
              <ToggleSwitch
                  :model-value="data.confirmed_attendance"
                  :input-id="`confirmed_attendance_${data.id}`"
                  :disabled="pendingGuestIds.has(data.id)"
                  @update:model-value="(value) => toggleChange(data.id, 'confirmed_attendance', value)"
              />
            </div>
          </template>
        </Column>
        <template #empty>Brak gości</template>
        <template #groupheader="{data}">
          <span>{{ data.flat_address }}</span>
        </template>
      </DataTable>

      <Paginator
          class="mt-4"
          :first="pagination.first"
          :rows="pagination.rowsPerPage"
          :totalRecords="pagination.total"
          :rowsPerPageOptions="[10, 20, 50, 100, 200]"
          template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink RowsPerPageDropdown CurrentPageReport"
          currentPageReportTemplate="{first}–{last} z {totalRecords}"
          @page="onPageChange"
      />
    </div>
  </div>
</template>

<style scoped>
  .load-error {
    padding: 1rem 1.25rem 0;
    color: #fca5a5;
  }

  .switch-center {
    display: flex;
    justify-content: center;
  }

  .counter {
    margin-right: 1rem;
  }
  .guest-table :deep(.p-toggleswitch.p-toggleswitch-checked .p-toggleswitch-slider),
  .guest-table :deep(.p-toggleswitch.p-toggleswitch-checked:not(.p-disabled):hover .p-toggleswitch-slider){
    background: #2e8a00;
  }

  .table {
    color: white;
    width: 100%;
    background: black;
    border-radius: 15px;
  }

  .guest-table {
    border-radius: 15px;
    overflow: hidden;
  }

  .guest-table :deep(.companion-row) > td {
    background: rgba(255, 255, 255, 0.04);
  }

  .guest-table :deep(.guest-row) > td:first-child,
  .guest-table :deep(.p-datatable-thead > tr:first-child > th:first-child){
    padding-left: 5rem;
  }

  .guest-name {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
  }

  .companion-label {
    margin-top: 0.15rem;
    color: #a3a3a3;
  }
</style>
