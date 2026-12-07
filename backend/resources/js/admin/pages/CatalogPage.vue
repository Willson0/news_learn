<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api';
import Modal from '../components/Modal.vue';
import ErrorText from '../components/ErrorText.vue';

const tab = ref('instruments');
const catalog = ref({ instruments: [], statuses: [] });
const materials = computed(() => tab.value === 'instruments');
const rows = computed(() => catalog.value[tab.value]);
const form = ref(null);
const removing = ref(false);
const busy = ref(false);
const error = ref('');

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
            <button class="btn btn-primary" @click="edit(null)">{{ materials ? 'Добавить материал' : 'Добавить статус' }}</button>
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
                <div class="tools"><button class="btn btn-secondary" @click="edit(row)">Изменить</button>
                    <button class="btn btn-ghost" @click="edit(row, true)">Удалить</button></div>
            </article>
            <p v-if="!rows.length" class="muted">Записей пока нет</p>
        </div>
        <Modal v-if="form" :title="removing ? 'Удалить «' + form.label + '»?' : (materials ? 'Материал отчёта' : 'Статус отчёта')" @close="!busy && (form = null)">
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
                        <label class="field"><span>Иконка · PNG, JPEG или WebP до 2 МБ</span>
                            <input type="file" class="input" accept="image/png,image/jpeg,image/webp" @change="form.icon = $event.target.files[0]">
                        </label>
                        <label v-if="form.icon_url && !form.icon"><input type="checkbox" v-model="form.clear_icon"> Убрать текущую иконку</label>
                    </template>
                    <template v-else>
                        <label><input type="checkbox" v-model="form.visible"> Открыть отчёт и чат пользователям с подпиской</label>
                        <label><input type="checkbox" v-model="form.notify" :disabled="!form.visible"> Отправлять push при первой публикации</label>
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
