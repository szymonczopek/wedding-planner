<script setup>
import {computed, nextTick, reactive, ref, watch} from 'vue'
import AutoComplete from 'primevue/autocomplete'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import RadioButton from 'primevue/radiobutton'
import Select from 'primevue/select'
import FormField from './FormField.vue'
import api from '../../api/client.js'
import {getValidationErrors} from '../../api/errors.js'
import {acquaintanceTypes, diets} from '../../constants/guests.js'
import {useAuth} from '../../composables/useAuth.js'
import {useGuest} from '../../composables/useGuest.js'

const props = defineProps({
  visible: {type: Boolean, default: false},
  guest: {type: Object, default: null},
})

const emit = defineEmits(['update:visible', 'created', 'updated'])

const {user} = useAuth()
const {searchAddresses, searchPolishAddresses, fetchGuestsList} = useGuest()

const isSubmitting = ref(false)
const errors = ref({})
const isCompanion = ref(false)
const addressMode = ref('existing')
const selectedAddress = ref(null)
const addressSuggestions = ref([])
const selectedPolishAddress = ref(null)
const polishAddressSuggestions = ref([])
const guests = ref([])
const isSearchingAddress = ref(false)
const isSearchingPolishAddress = ref(false)
const addressSearchInputProps = {
  name: 'place-search-query',
  autocomplete: 'one-time-code',
  'data-form-type': 'other',
  'data-lpignore': 'true',
  'data-1p-ignore': 'true',
  spellcheck: 'false',
}
let lastAddressQuery = ''
let lastPolishAddressQuery = ''

const selectedWedding = computed(() => {
  const weddings = user.value?.weddings ?? []

  return weddings.find((wedding) => wedding.pivot?.selected) ?? weddings[0] ?? null
})

const selectedAddressId = computed(() => selectedAddress.value?.id ?? null)

const isGroom = computed(() => selectedWedding.value?.pivot?.role === 'groom')

const isEdit = computed(() => !!props.guest)

const hasCompanion = computed(() => props.guest?.companion)

const currentAddress = computed(() => props.guest?.address ?? props.guest?.guest_address ?? null)
const isPrefilling = ref(false)

function emptyAddress() {
  return {
    street: '',
    house_number: '',
    local_number: '',
    city: '',
    district: '',
    postal_code: '',
    country: 'Polska',
  }
}

function addressFromGuest(guest) {
  const address = guest?.address ?? guest?.guest_address ?? null

  return {
    street: address?.street ?? '',
    house_number: address?.house_number ?? '',
    local_number: address?.local_number ?? '',
    city: address?.city ?? '',
    district: address?.district ?? '',
    postal_code: address?.postal_code ?? '',
    country: address?.country ?? 'Polska',
  }
}

function emptyForm() {
  return {
    name: null,
    surname: null,
    acquaintance_type: null,
    child: false,
    guest_side: isGroom.value ? 'groom' : 'bride',
    diet: diets[0]?.value ?? null,
    main_guest_id: null,
    address: emptyAddress(),
  }
}

const form = reactive(emptyForm())

const guestOptions = computed(() => {
  const options = guests.value
    .filter((guest) => guest.id !== props.guest?.id)
    .map((guest) => ({
      label: `${guest.name} ${guest.surname}`,
      value: guest.id,
    }))

  const mainGuest = props.guest?.main_guest

  if (mainGuest && !options.some((option) => option.value === mainGuest.id)) {
    options.unshift({
      label: `${mainGuest.name} ${mainGuest.surname}`,
      value: mainGuest.id,
    })
  }

  return options
})

const filteredAcquaintanceTypes = computed(() =>
    acquaintanceTypes.slice(0, -1)
)

function resetForm() {
  Object.assign(form, emptyForm())
  errors.value = {}
  isSubmitting.value = false
  isCompanion.value = false
  addressMode.value = 'existing'
  selectedAddress.value = null
  addressSuggestions.value = []
  selectedPolishAddress.value = null
  polishAddressSuggestions.value = []
  isSearchingAddress.value = false
  isSearchingPolishAddress.value = false
  lastAddressQuery = ''
  lastPolishAddressQuery = ''
}

function fillFormFromGuest(guest) {
  const address = guest.address ?? guest.guest_address ?? null

  isPrefilling.value = true
  Object.assign(form, {
    name: guest.name ?? '',
    surname: guest.surname ?? '',
    acquaintance_type: guest.acquaintance_type ?? null,
    child: !!guest.child,
    guest_side:
      guest.groom_guest === true
        ? 'groom'
        : guest.groom_guest === false
          ? 'bride'
          : 'both',
    diet: guest.diet ?? diets[0]?.value ?? null,
    main_guest_id: guest.main_guest_id ?? null,
    address: addressFromGuest(guest),
  })
  errors.value = {}
  isSubmitting.value = false
  isCompanion.value = !!guest.main_guest_id
  addressMode.value = guest.address_id ? 'edit' : 'empty'
  selectedAddress.value = address ? {...address, label: formatAddress(address)} : null
  addressSuggestions.value = []
  selectedPolishAddress.value = null
  polishAddressSuggestions.value = []
  isSearchingAddress.value = false
  isSearchingPolishAddress.value = false
  lastAddressQuery = ''
  lastPolishAddressQuery = ''

  nextTick(() => {
    isPrefilling.value = false
  })
}

function addressPayload() {
  return {
    street: form.address.street || null,
    house_number: form.address.house_number,
    local_number: form.address.local_number || null,
    city: form.address.city,
    district: form.address.district || null,
    postal_code: form.address.postal_code || null,
    country: form.address.country || null,
  }
}

function formatAddress(address) {
  const street = [address.street, address.house_number].filter(Boolean).join(' ')
  const localNumber = address.local_number ? `/${address.local_number}` : ''
  const city = [address.postal_code, address.city].filter(Boolean).join(' ')

  if (!address.street) {
    return [
      [address.city, address.house_number].filter(Boolean).join(' '),
      address.postal_code ? city : null,
      address.country,
    ].filter(Boolean).join(', ')
  }

  return [`${street}${localNumber}`, city, address.country].filter(Boolean).join(', ')
}

async function searchAddress(event) {
  const query = (event?.query ?? '').trim()
  lastAddressQuery = query

  isSearchingAddress.value = true

  try {
    const data = await searchAddresses(query)

    if (lastAddressQuery !== query) {
      return
    }

    addressSuggestions.value = data.map((address) => ({
      ...address,
      label: formatAddress(address),
    }))
  } catch {
    if (lastAddressQuery === query) {
      addressSuggestions.value = []
    }
  } finally {
    if (lastAddressQuery === query) {
      isSearchingAddress.value = false
    }
  }
}

async function searchPolishAddress(event) {
  const query = (event?.query ?? '').trim()
  lastPolishAddressQuery = query

  if (query.length < 2) {
    polishAddressSuggestions.value = []
    isSearchingPolishAddress.value = false
    return
  }

  isSearchingPolishAddress.value = true

  try {
    const data = await searchPolishAddresses(query)

    if (lastPolishAddressQuery !== query) {
      return
    }

    polishAddressSuggestions.value = data
  } catch {
    if (lastPolishAddressQuery === query) {
      polishAddressSuggestions.value = []
    }
  } finally {
    if (lastPolishAddressQuery === query) {
      isSearchingPolishAddress.value = false
    }
  }
}

function selectPolishAddress(event) {
  const address = event?.value

  if (!address) {
    return
  }

  form.address.street = address.street ?? ''
  form.address.city = address.city ?? ''
  form.address.district = address.district ?? ''
  form.address.postal_code = address.postal_code ?? ''
  form.address.country = address.country ?? 'Polska'

  delete errors.value['address.street']
  delete errors.value['address.city']
  delete errors.value['address.district']
  delete errors.value['address.postal_code']
  delete errors.value['address.country']
}

function selectExistingAddress(event) {
  const address = event?.value

  if (!address) {
    return
  }

  form.address.street = address.street ?? ''
  form.address.house_number = address.house_number ?? ''
  form.address.local_number = address.local_number ?? ''
  form.address.city = address.city ?? ''
  form.address.district = address.district ?? ''
  form.address.postal_code = address.postal_code ?? ''
  form.address.country = address.country ?? 'Polska'

  delete errors.value.address_id
  delete errors.value['address.house_number']
  delete errors.value['address.city']
}

function clearPolishAddress() {
  form.address.street = ''
  form.address.city = ''
  form.address.district = ''
  form.address.postal_code = ''
  form.address.country = 'Polska'
}

async function loadGuests() {
  try {
    guests.value = await fetchGuestsList()
  } catch {
    guests.value = []
  }
}

async function submitGuest(keepOpen = false) {
  errors.value = {}

  if (isCompanion.value) {
    if (!form.main_guest_id) {
      errors.value = {main_guest_id: ['Wybierz głównego gościa']}
      return
    }
  } else if (addressMode.value === 'existing' && !selectedAddressId.value) {
    errors.value = {address_id: ['Wybierz adres z wyszukiwarki']}
    return
  }

  isSubmitting.value = true

  try {
    const payload = {
      name: form.name,
      surname: form.surname,
      acquaintance_type: form.acquaintance_type,
      child: form.child,
      diet: form.diet
    }

    if (!isCompanion.value) {
      payload.groom_guest =
        form.guest_side === 'groom'
          ? true
          : form.guest_side === 'bride'
            ? false
            : null
    }

    if (isEdit.value) {
      payload.main_guest_id = form.main_guest_id || null
    } else if (form.main_guest_id) {
      payload.main_guest_id = form.main_guest_id
    }

    if (!isCompanion.value) {
      if (addressMode.value === 'empty') {
        payload.address_mode = 'empty'
        payload.address_id = null;
        payload.address = null;
      }
      else if (addressMode.value === 'existing') {
        payload.address_id = selectedAddressId.value

        if (isEdit.value) {
          payload.address_mode = 'existing'
        }
      } else {
        payload.address = addressPayload()

        if (isEdit.value) {
          payload.address_mode = addressMode.value
        }
      }
    }

    if (isEdit.value) {
      await api.patch(`/guests/${props.guest.id}`, payload)
      emit('updated')
    } else {
      await api.post('/guests', payload)
      emit('created')
    }

    if (keepOpen && !isEdit.value) {
      resetForm()
      await loadGuests()
    } else {
      emit('update:visible', false)
      await loadGuests()
    }
  } catch (e) {
    errors.value = getValidationErrors(e)
  } finally {
    isSubmitting.value = false
  }
}

function closeModal() {
  emit('update:visible', false)
}

watch(isCompanion, (value) => {
  if (isPrefilling.value) {
    return
  }

  const {child, diet} = form

  Object.assign(form, emptyForm())
  form.child = child
  form.diet = diet
  errors.value = {}
  addressMode.value = 'existing'
  selectedAddress.value = null
  addressSuggestions.value = []
  selectedPolishAddress.value = null
  polishAddressSuggestions.value = []
  isSearchingAddress.value = false
  isSearchingPolishAddress.value = false
  lastAddressQuery = ''
  lastPolishAddressQuery = ''

  if (value) {
    form.acquaintance_type = 'plus_one'
  }
})

watch(addressMode, (mode) => {
  if (isPrefilling.value) {
    return
  }

  if (mode === 'new') {
    Object.assign(form.address, emptyAddress())
    selectedAddress.value = null
    selectedPolishAddress.value = null
    addressSuggestions.value = []
    polishAddressSuggestions.value = []
    return
  }

  if (mode === 'edit') {
    const address = currentAddress.value

    Object.assign(form.address, addressFromGuest(props.guest))
    selectedAddress.value = address ? {...address, label: formatAddress(address)} : null
  }

  if (mode === 'empty') {
    Object.assign(form.address, null)
  }
})

watch(
    () => props.visible,
    async (visible) => {
      if (!visible) {
        return
      }

      if (isEdit.value) {
        fillFormFromGuest(props.guest)
      } else {
        resetForm()
      }

      await loadGuests()
    },
)
</script>

<template>
  <Dialog
      :visible="visible"
      :header="isEdit ? 'Edytuj gościa' : 'Dodaj gościa'"
      modal
      :draggable="true"
      :style="{ width: '42rem' }"
      :breakpoints="{ '640px': '95vw' }"
      @update:visible="emit('update:visible', $event)"
  >
    <form id="add-guest-form" class="guest-form" autocomplete="off" @submit.prevent="submitGuest">
      <div class="checkbox-item" v-if="!hasCompanion" >
        <Checkbox v-model="isCompanion" inputId="guest-companion" binary/>
        <label for="guest-companion">Jest to Osoba towarzysząca</label>
      </div>
      Dane
      <div class="form-grid">
        <FormField id="guest-name" v-if="!isCompanion" label="Imię" :error="errors.name?.[0]">
          <template #default="{ id, invalid }">
            <InputText :id="id" v-model="form.name" type="text" :invalid="invalid" fluid/>
          </template>
        </FormField>
        <FormField id="guest-surname" v-if="!isCompanion" label="Nazwisko" :error="errors.surname?.[0]">
          <template #default="{ id, invalid }">
            <InputText :id="id" v-model="form.surname" type="text" :invalid="invalid" fluid/>
          </template>
        </FormField>
        <FormField v-if="!isCompanion" id="guest-acquaintance-type" label="Rodzaj znajomości" :error="errors.acquaintance_type?.[0]">
          <template #default="{ id, invalid }">
            <Select
                :inputId="id"
                v-model="form.acquaintance_type"
                :options="filteredAcquaintanceTypes"
                optionLabel="label"
                optionValue="value"
                :invalid="invalid"
                fluid
            />
          </template>
        </FormField>
        <FormField id="guest-diet" label="Dieta" :error="errors.diet?.[0]">
          <template #default="{ id, invalid }">
            <Select
                :inputId="id"
                v-model="form.diet"
                :options="diets"
                optionLabel="label"
                optionValue="value"
                :invalid="invalid"
                fluid
            />
          </template>
        </FormField>
        <div>
          <div class='sideRadioButtons' v-if="!isCompanion">
            Strona:
            <div class="checkbox-item">
              <RadioButton
                  v-model="form.guest_side"
                  inputId="guest-groom-side"
                  name="groom-guest-side"
                  value="groom"
              />
              <label for="guest-groom-side">Gość Pana Młodego</label>
            </div>
            <div class="checkbox-item">
              <RadioButton
                  v-model="form.guest_side"
                  inputId="guest-bride-side"
                  name="groom-guest-side"
                  value="bride"
              />
              <label for="guest-bride-side">Gość Panny Młodej</label>
            </div>
            <div class="checkbox-item">
              <RadioButton
                  v-model="form.guest_side"
                  inputId="guest-both"
                  name="groom-guest-side"
                  value="both"
              />
              <label for="guest-both">Gość wspólny</label>
            </div>
          </div>
          <div class="checkbox-item">
            <Checkbox v-model="form.child" inputId="guest-child" binary/>
            <label for="guest-child">Dziecko</label>
          </div>
        </div>
        <div v-if="isCompanion" class="full-width">
          Czyja to osoba towarzysząca?
          <div class="mt-4">
            <FormField id="guest-main-guest" label="Gość główny" :error="errors.main_guest_id?.[0]">
              <template #default="{ id, invalid }">
                <Select
                    :inputId="id"
                    v-model="form.main_guest_id"
                    :options="guestOptions"
                    optionLabel="label"
                    optionValue="value"
                    filter
                    showClear
                    :invalid="invalid"
                    fluid
                />
              </template>
            </FormField>
          </div>
        </div>
        <div v-if="!isCompanion" class="address-mode">
          Adres:
          <div class="address-mode-option">
            <RadioButton
                v-model="addressMode"
                inputId="address-mode-existing"
                name="address-mode"
                value="existing"
            />
            <label for="address-mode-existing">Dołącz do zapisanego adresu istniejącego gościa</label>
          </div>
          <div v-if='isEdit && currentAddress && !currentAddress.empty_address' class="address-mode-option mb-4">
            <RadioButton
                v-model="addressMode"
                inputId="address-mode-edit"
                name="address-mode"
                value="edit"
            />
            <label for="address-mode-edit">Edytuj ten adres</label>
          </div>
          <div class="address-mode-option mb-4">
            <RadioButton
                v-model="addressMode"
                inputId="address-mode-new"
                name="address-mode"
                value="new"
            />
            <label for="address-mode-new">Dodaj nowy adres</label>
          </div>
          <div class="address-mode-option mb-4">
            <RadioButton
                v-model="addressMode"
                inputId="address-mode-empty"
                name="address-mode"
                value="empty"
            />
            <label for="address-mode-empty">Nie znam adresu</label>
          </div>

          <div v-if="!isCompanion && addressMode === 'existing'" class="form-grid">
            <FormField class="full-width" id="address-search" label="Wyszukiwarka adresu" :error="errors.address_id?.[0]">
              <template #default="{ id, invalid }">
                <AutoComplete
                    :inputId="id"
                    v-model="selectedAddress"
                    :suggestions="addressSuggestions"
                    optionLabel="label"
                    dataKey="id"
                    :delay="300"
                    :minLength="2"
                    completeOnFocus
                    :loading="isSearchingAddress"
                    showClear
                    placeholder="Wybierz adres"
                    emptySearchMessage="Brak wyników"
                    :invalid="invalid"
                    fluid
                    @complete="searchAddress"
                    @option-select="selectExistingAddress"
                />
              </template>
            </FormField>
          </div>

          <div v-if="!isCompanion && (addressMode === 'new' || addressMode === 'edit')" class="form-grid">
            <div class="full-width">
              <FormField
                  id="place-search-query"
                  label="Wyszukaj miejscowość lub ulicę"
              >
                <template #default="{ id, invalid }">
                  <AutoComplete
                      :inputId="id"
                      v-model="selectedPolishAddress"
                      :suggestions="polishAddressSuggestions"
                      optionLabel="label"
                      dataKey="id"
                      :delay="300"
                      :minLength="2"
                      :loading="isSearchingPolishAddress"
                      :inputProps="addressSearchInputProps"
                      showClear
                      placeholder="np. Warszawa Puławska"
                      emptySearchMessage="Brak wyników"
                      :invalid="invalid"
                      fluid
                      @complete="searchPolishAddress"
                      @option-select="selectPolishAddress"
                      @clear="clearPolishAddress"
                  />
                </template>
              </FormField>
            </div>
            <FormField id="address-city" label="Miejscowość" :error="errors['address.city']?.[0]">
              <template #default="{ id, invalid }">
                <InputText
                    :id="id"
                    v-model="form.address.city"
                    type="text"
                    autocomplete="off"
                    :invalid="invalid"
                    fluid
                />
              </template>
            </FormField>
            <FormField id="address-street" label="Ulica" :error="errors['address.street']?.[0]">
              <template #default="{ id, invalid }">
                <InputText
                    :id="id"
                    v-model="form.address.street"
                    type="text"
                    autocomplete="off"
                    :invalid="invalid"
                    fluid
                />
              </template>
            </FormField>
            <div class="full-width">
              <FormField id="address-district" label="Powiat" :error="errors['address.district']?.[0]">
                <template #default="{ id, invalid }">
                  <InputText
                      :id="id"
                      v-model="form.address.district"
                      type="text"
                      autocomplete="off"
                      :invalid="invalid"
                      fluid
                  />
                </template>
              </FormField>
            </div>
            <FormField id="address-house-number" label="Numer domu" :error="errors['address.house_number']?.[0]">
              <template #default="{ id, invalid }">
                <InputText
                    :id="id"
                    v-model="form.address.house_number"
                    type="text"
                    autocomplete="off"
                    :invalid="invalid"
                    fluid
                />
              </template>
            </FormField>
            <FormField id="address-local-number" label="Numer lokalu" :error="errors['address.local_number']?.[0]">
              <template #default="{ id, invalid }">
                <InputText
                    :id="id"
                    v-model="form.address.local_number"
                    type="text"
                    autocomplete="off"
                    :invalid="invalid"
                    fluid
                />
              </template>
            </FormField>
          </div>
        </div>
      </div>

      <div class="modal-actions">
        <Button type="button" label="Anuluj" severity="secondary" text @click="closeModal"/>
        <Button type="submit" :label="isEdit ? 'Zapisz' : 'Dodaj'" :loading="isSubmitting"/>
        <Button
            type="button"
            v-if="!isEdit"
            label="Dodaj i dodaj kolejnego"
            :loading="isSubmitting"
            @click="submitGuest(true)"
        />
      </div>
    </form>
  </Dialog>
</template>

<style scoped>
.guest-form {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1rem;
}

.full-width {
  grid-column: 1 / -1;
}

.address-mode {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.address-mode-option {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.checkbox-item {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin: 0.5rem 0;
}


.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  margin-top: 0.5rem;
}

@media (max-width: 640px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
