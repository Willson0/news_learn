<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { api, session } from '../api';
import Modal from '../components/Modal.vue';
import ErrorText from '../components/ErrorText.vue';

const tab = ref('instruments');
const catalog = ref({ instruments: [], statuses: [] });
const materials = computed(() => tab.value === 'instruments');
const canEdit = computed(() => session.features[materials.value ? 'report_categories' : 'report_statuses']);
const rows = computed(() => catalog.value[tab.value]);
const form = ref(null);
const removing = ref(false);
const busy = ref(false);
const error = ref('');
const preview = ref('');
function releasePreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = '';
}
watch(() => form.value?.icon, file => {
    releasePreview();
    if (file) preview.value = URL.createObjectURL(file);
});
onUnmounted(releasePreview);

async function load() {
    const [materials, statuses] = await Promise.all([api('GET', '/instruments'), api('GET', '/statuses')]);
    catalog.value = { instruments: materials.data, statuses: statuses.data };
}
onMounted(() => load().catch(e => { error.value = e.message; }));

function edit(row, remove = false) {
    error.value = '';
    removing.value = remove;
    form.value = { label: '', position: Math.min(9999, Math.max(-1, ...rows.value.map(r => r.position)) + 1),
        visible: false, notify: false, ...row, replacement: '', icon: null, clear_icon: false };
}
async function submit() {
    busy.value = true;
    error.value = '';
    try {
        const f = form.value;
        const path = '/' + tab.value + (f.key ? '/' + f.key : '');
        if (removing.value) {
            await api('DELETE', path, { replacement: f.replacement });
        } else if (materials.value) {
            const data = new FormData();
            data.append('label', f.label);
            data.append('position', f.position);
            data.append('clear_icon', f.clear_icon ? '1' : '0');
            if (f.icon) data.append('icon', f.icon);
            await api('POST', path, data);
        } else {
            await api('POST', path, { label: f.label, position: f.position, visible: f.visible, notify: f.visible && f.notify });
        }
        form.value = null;
        await load();
    } catch (e) {
        error.value = e.errors?.replacement ? 'Выберите замену для связанных отчётов.' : e.message;
    } finally { busy.value = false; }
}
</script>

<template>
    <section class="catalog">
        <header class="page-head"><h1>Справочники отчётов</h1>
            <button v-if="canEdit" class="btn btn-primary" @click="edit(null)">{{ materials ? 'Добавить материал' : 'Добавить статус' }}</button>
        </header>
        <div class="tabs">
            <button v-for="(label, key) in { instruments: 'Материалы', statuses: 'Статусы' }" :key="key"
                class="btn" :aria-pressed="tab === key" @click="tab = key">{{ label }}</button>
        </div>
        <ErrorText v-if="!form" :message="error" />
        <div class="entries">
            <article v-for="row in rows" :key="row.key">
                <div v-if="materials" class="symbol"><img v-if="row.icon_url" :src="row.icon_url" alt=""><span v-else>{{ row.label.slice(0, 1) }}</span></div>
                <div class="identity"><strong>{{ row.label }}</strong>
                    <div class="muted small">{{ materials ? 'Порядок · ' + row.position : (row.visible ? 'Доступен подписчикам' : 'Только администраторы') + (row.visible && row.notify ? ' · Push включён' : '') }}</div>
                </div>
                <div v-if="canEdit" class="tools"><button class="btn btn-secondary" @click="edit(row)">Изменить</button>
                    <button class="btn btn-ghost" @click="edit(row, true)">Удалить</button></div>
            </article>
            <p v-if="!rows.length" class="muted">Записей пока нет</p>
        </div>
        <Modal v-if="form && canEdit" :title="removing ? 'Удалить «' + form.label + '»?' : (materials ? 'Материал отчёта' : 'Статус отчёта')" @close="!busy && (form = null)">
            <form class="form" @submit.prevent="submit">
                <template v-if="removing">
                    <label class="field"><span>Замена в существующих отчётах</span>
                        <select v-model="form.replacement" class="input"><option value="">Оставить пустым, если запись не используется</option>
                            <option v-for="r in rows.filter(r => r.key !== form.key)" :key="r.key" :value="r.key">{{ r.label }}</option>
                        </select>
                    </label>
                </template>
                <template v-else>
                    <label class="field"><span>Название</span><input v-model.trim="form.label" required maxlength="80" class="input"></label>
                    <label class="field"><span>Порядок в списке</span><input v-model.number="form.position" type="number" required min="0" max="9999" class="input"></label>
                    <template v-if="materials">
                        <div class="icon-field">
                            <div class="symbol preview"><img v-if="preview || (form.icon_url && !form.clear_icon)" :src="preview || form.icon_url" alt="Предпросмотр иконки"><span v-else>{{ form.label.slice(0, 1) || '—' }}</span></div>
                            <label class="field"><span>Иконка</span>
                            <input type="file" class="input" accept="image/png,image/jpeg,image/webp" @change="form.icon = $event.target.files[0]">
                                <small class="muted">PNG, JPEG или WebP · до 2 МБ и 2048 × 2048</small>
                            </label>
                        </div>
                        <label v-if="form.icon_url && !form.icon"><input type="checkbox" v-model="form.clear_icon"> Убрать текущую иконку</label>
                    </template>
                    <template v-else>
                        <label class="setting"><input type="checkbox" v-model="form.visible"> <span>Доступ для подписчиков<small>Показывать отчёт в ленте и открывать его чат.</small></span></label>
                        <label class="setting"><input type="checkbox" v-model="form.notify" :disabled="!form.visible"> <span>Push при первой публикации<small>Уведомить подписчиков, которые включили рассылку.</small></span></label>
                    </template>
                </template>
                <ErrorText :message="error" />
                <div class="dialog-actions"><button type="button" class="btn" :disabled="busy" @click="form = null">Отмена</button>
                    <button class="btn btn-primary" :disabled="busy">{{ removing ? 'Удалить' : 'Сохранить' }}</button></div>
            </form>
        </Modal>
    </section>
</template>

<style scoped>
.catalog {max-width: 920px}
.icon-field {display:flex;align-items:center;gap:12px}
.icon-field .field {flex:1;min-width:0}
.preview {flex-shrink:0}
.setting {display:flex;gap:12px;align-items:flex-start;border-top:1px solid var(--color-divider);padding-top:12px;cursor:pointer}
.setting input {width:18px;height:18px;flex-shrink:0;accent-color:var(--color-accent)}
.setting small {display:block;color:var(--color-muted);margin-top:3px}
.catalog :deep(.modal) {max-height:calc(100dvh - 32px);overscroll-behavior:contain}
.catalog :deep(.dialog-actions button) {min-height:44px}
.tabs,.tools {display:flex;gap:8px;flex-wrap:wrap}
.tabs .btn[aria-pressed=true] {background:var(--color-accent-100);color:var(--color-accent-800)}
.entries {border-top:1px solid var(--color-divider)}
article {display:flex;align-items:center;gap:16px;padding:14px 0;border-bottom:1px solid var(--color-divider);flex-wrap:wrap}
.identity {flex:1 1 190px;overflow-wrap:anywhere}
.symbol {width:44px;height:44px;border-radius:10px;display:grid;place-items:center;background:var(--color-surface);color:var(--color-accent)}
.symbol img {width:28px;height:28px;object-fit:contain}
.tools button,.tabs button {min-height:44px}
@media(max-width:550px){.catalog h1{font-size:28px}.identity{flex-basis:65%}.tools{margin-left:auto}}
</style>
