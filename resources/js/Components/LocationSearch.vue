<script setup>
import { ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    latitude: { type: [Number, null], default: null },
    longitude: { type: [Number, null], default: null },
});

const emit = defineEmits(['update:modelValue', 'update:latitude', 'update:longitude']);

const query = ref(props.modelValue);
const results = ref([]);
const searching = ref(false);
const showResults = ref(false);
const selectedPlace = ref(null);
let debounceTimer = null;

watch(() => props.modelValue, (val) => {
    if (val !== query.value) query.value = val;
});

function onInput() {
    emit('update:modelValue', query.value);
    selectedPlace.value = null;

    clearTimeout(debounceTimer);
    if (query.value.length < 2) {
        results.value = [];
        showResults.value = false;
        return;
    }

    debounceTimer = setTimeout(searchLocation, 400);
}

async function searchLocation() {
    if (!query.value || query.value.length < 2) return;

    searching.value = true;
    try {
        const params = new URLSearchParams({
            q: query.value,
            format: 'json',
            limit: '8',
            addressdetails: '1',
        });
        const response = await fetch(`https://nominatim.openstreetmap.org/search?${params}`, {
            headers: { 'Accept-Language': 'en' },
        });
        if (!response.ok) throw new Error('Search failed');
        results.value = await response.json();
        showResults.value = results.value.length > 0;
    } catch (e) {
        results.value = [];
    } finally {
        searching.value = false;
    }
}

function selectResult(place) {
    query.value = place.display_name;
    selectedPlace.value = place;
    showResults.value = false;

    emit('update:modelValue', place.display_name);
    emit('update:latitude', parseFloat(place.lat));
    emit('update:longitude', parseFloat(place.lon));
}

function onBlur() {
    // Delay to allow click on result
    setTimeout(() => { showResults.value = false; }, 200);
}

function onFocus() {
    if (results.value.length > 0 && !selectedPlace.value) {
        showResults.value = true;
    }
}

function placeIcon(type) {
    if (type === 'building' || type === 'office' || type === 'industrial') return 'building';
    if (type === 'city' || type === 'town' || type === 'village') return 'city';
    if (type === 'country') return 'country';
    return 'pin';
}

function shortAddress(place) {
    const parts = place.display_name.split(', ');
    if (parts.length <= 3) return place.display_name;
    return parts.slice(0, 3).join(', ');
}
</script>

<template>
    <div class="relative">
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Location</label>
        <div class="relative">
            <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>
            <input
                v-model="query"
                @input="onInput"
                @blur="onBlur"
                @focus="onFocus"
                type="text"
                placeholder="Search location... e.g. icolo Nairobi"
                class="w-full rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 pl-9 pr-10 py-2 text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none"
            />
            <div v-if="searching" class="absolute inset-y-0 right-0 flex items-center pr-3">
                <svg class="animate-spin h-4 w-4 text-gray-400" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                </svg>
            </div>
            <div v-else-if="selectedPlace" class="absolute inset-y-0 right-0 flex items-center pr-3">
                <svg class="w-4 h-4 text-green-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                </svg>
            </div>
        </div>

        <!-- Results dropdown -->
        <div
            v-if="showResults"
            class="absolute z-50 mt-1 w-full bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-600 shadow-lg max-h-72 overflow-y-auto"
        >
            <button
                v-for="(place, idx) in results"
                :key="idx"
                type="button"
                @mousedown.prevent="selectResult(place)"
                class="w-full text-left px-3 py-2.5 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors border-b border-gray-100 dark:border-gray-700 last:border-b-0"
            >
                <div class="flex items-start gap-2.5">
                    <div class="flex-shrink-0 mt-0.5">
                        <svg class="w-4 h-4 text-red-500" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">
                            {{ shortAddress(place) }}
                        </div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 truncate mt-0.5">
                            {{ place.display_name }}
                        </div>
                        <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                            {{ parseFloat(place.lat).toFixed(5) }}, {{ parseFloat(place.lon).toFixed(5) }}
                            <span v-if="place.type" class="ml-2 text-gray-300">{{ place.type }}</span>
                        </div>
                    </div>
                </div>
            </button>
        </div>

        <!-- Coordinates display -->
        <div v-if="latitude && longitude" class="mt-1.5 flex items-center gap-2">
            <span class="text-xs text-green-600 font-medium flex items-center gap-1">
                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                </svg>
                Coordinates set
            </span>
            <span class="text-xs text-gray-400 font-mono">{{ latitude?.toFixed(5) }}, {{ longitude?.toFixed(5) }}</span>
        </div>
    </div>
</template>
