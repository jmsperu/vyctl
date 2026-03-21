<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    node: Object,
    pkiConfig: Object,
    error: String,
});

const activeTab = ref('ca');
const showGenerateForm = ref(false);

const cas = computed(() => {
    if (!props.pkiConfig?.ca) return [];
    return Object.entries(props.pkiConfig.ca).map(([name, config]) => ({
        name,
        certificate: config.certificate ? 'Present' : 'Missing',
        private_key: config['private']?.key ? 'Present' : 'Missing',
    }));
});

const certificates = computed(() => {
    if (!props.pkiConfig?.certificate) return [];
    return Object.entries(props.pkiConfig.certificate).map(([name, config]) => ({
        name,
        certificate: config.certificate ? 'Present' : 'Missing',
        private_key: config['private']?.key ? 'Present' : 'Missing',
    }));
});

const keyPairs = computed(() => {
    if (!props.pkiConfig?.['key-pair']) return [];
    return Object.entries(props.pkiConfig['key-pair']).map(([name, config]) => ({
        name,
        public_key: config['public']?.key ? 'Present' : 'Missing',
        private_key: config['private']?.key ? 'Present' : 'Missing',
    }));
});

const genForm = ref({
    type: 'ca',
    name: '',
    common_name: '',
    country: '',
    organization: '',
    key_size: 2048,
    key_type: 'rsa',
});

function generate() {
    router.post(route('pki.generate'), genForm.value, {
        onSuccess: () => { showGenerateForm.value = false; },
    });
}

function deletePki(type, name) {
    if (confirm(`Delete ${type} "${name}"? This cannot be undone.`)) {
        router.delete(route('pki.destroy', { type, name }));
    }
}
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">PKI Management</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ node?.name }} &mdash; {{ node?.host }}</p>
            </div>
            <button
                @click="showGenerateForm = !showGenerateForm"
                class="px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700"
            >
                Generate
            </button>
        </div>

        <div v-if="error" class="rounded-xl border border-red-200 bg-red-50 p-6 mb-6">
            <h3 class="font-medium text-red-800">Error</h3>
            <p class="text-sm text-red-600 mt-1">{{ error }}</p>
        </div>

        <!-- Generate Form -->
        <div v-if="showGenerateForm" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 mb-4">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-4">Generate PKI Object</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Type</label>
                    <select v-model="genForm.type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="ca">Certificate Authority</option>
                        <option value="certificate">Certificate</option>
                        <option value="key-pair">Key Pair</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                    <input v-model="genForm.name" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="my-ca" />
                </div>
                <div v-if="genForm.type !== 'key-pair'">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Common Name</label>
                    <input v-model="genForm.common_name" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="example.com" />
                </div>
                <div v-if="genForm.type !== 'key-pair'">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Country</label>
                    <input v-model="genForm.country" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="US" maxlength="2" />
                </div>
                <div v-if="genForm.type !== 'key-pair'">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Organization</label>
                    <input v-model="genForm.organization" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="My Org" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Key Type</label>
                    <select v-model="genForm.key_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="rsa">RSA</option>
                        <option value="ec">EC</option>
                    </select>
                </div>
                <div v-if="genForm.key_type === 'rsa'">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Key Size</label>
                    <select v-model="genForm.key_size" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option :value="2048">2048</option>
                        <option :value="4096">4096</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button @click="showGenerateForm = false" class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                <button @click="generate" class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700">Generate</button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="border-b border-gray-200 dark:border-gray-700 mb-4">
            <nav class="flex gap-4">
                <button
                    v-for="tab in ['ca', 'certificate', 'key-pair']"
                    :key="tab"
                    @click="activeTab = tab"
                    class="pb-2 text-sm font-medium border-b-2 transition-colors"
                    :class="activeTab === tab ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                >
                    {{ tab === 'ca' ? 'Certificate Authorities' : tab === 'certificate' ? 'Certificates' : 'Key Pairs' }}
                </button>
            </nav>
        </div>

        <!-- CAs -->
        <div v-if="activeTab === 'ca'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Certificate</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Private Key</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="ca in cas" :key="ca.name" class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-900">{{ ca.name }}</td>
                        <td class="px-5 py-3">
                            <span :class="ca.certificate === 'Present' ? 'text-green-600' : 'text-red-600'" class="text-xs font-medium">{{ ca.certificate }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <span :class="ca.private_key === 'Present' ? 'text-green-600' : 'text-red-600'" class="text-xs font-medium">{{ ca.private_key }}</span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button @click="deletePki('ca', ca.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </td>
                    </tr>
                    <tr v-if="!cas.length">
                        <td colspan="4" class="px-5 py-8 text-center text-gray-400">No certificate authorities configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Certificates -->
        <div v-if="activeTab === 'certificate'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Certificate</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Private Key</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="cert in certificates" :key="cert.name" class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-900">{{ cert.name }}</td>
                        <td class="px-5 py-3">
                            <span :class="cert.certificate === 'Present' ? 'text-green-600' : 'text-red-600'" class="text-xs font-medium">{{ cert.certificate }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <span :class="cert.private_key === 'Present' ? 'text-green-600' : 'text-red-600'" class="text-xs font-medium">{{ cert.private_key }}</span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button @click="deletePki('certificate', cert.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </td>
                    </tr>
                    <tr v-if="!certificates.length">
                        <td colspan="4" class="px-5 py-8 text-center text-gray-400">No certificates configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Key Pairs -->
        <div v-if="activeTab === 'key-pair'" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Name</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Public Key</th>
                        <th class="text-left px-5 py-3 font-medium text-gray-500">Private Key</th>
                        <th class="text-right px-5 py-3 font-medium text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="kp in keyPairs" :key="kp.name" class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-900">{{ kp.name }}</td>
                        <td class="px-5 py-3">
                            <span :class="kp.public_key === 'Present' ? 'text-green-600' : 'text-red-600'" class="text-xs font-medium">{{ kp.public_key }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <span :class="kp.private_key === 'Present' ? 'text-green-600' : 'text-red-600'" class="text-xs font-medium">{{ kp.private_key }}</span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button @click="deletePki('key-pair', kp.name)" class="text-xs text-red-600 hover:text-red-800">Delete</button>
                        </td>
                    </tr>
                    <tr v-if="!keyPairs.length">
                        <td colspan="4" class="px-5 py-8 text-center text-gray-400">No key pairs configured.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
