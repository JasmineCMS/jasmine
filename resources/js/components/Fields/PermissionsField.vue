<script setup lang="ts">
import {computed, ref} from 'vue';
import {useI18n} from 'vue-i18n';

/** A model or page (`models.articles`), its actions, those beyond the standard ones, and those that go per locale. */
interface Row {
  group: string;
  key: string;
  label: string;
  actions: string[];
  extra: string[];
  localized: string[];
}

/** Any other permission, under the first segment of its key (`tasks.queues.order` under `tasks`). */
interface Section {
  key: string;
  label: string;
  items: Array<{permission: string; label: string; localized: boolean}>;
}

/** A grantable permission, and whether it may also be granted per locale. */
interface Grantable {
  p: string;
  localized: boolean;
}

const props = defineProps<{
  id: string;
  name: string;
  options: {
    rows: Row[];
    sections: Section[];
    actions: string[];
    locales: string[];
    [key: string]: any;
  };
  rtl: boolean;
  validation: Array<string>;
  invalid: boolean;
  errors: Record<string, string>;
  path: string;
}>();

/** The grants: `models.articles.edit` for every locale, `models.articles.edit:he` for one. */
const model = defineModel<string[] | null>({required: true});

const {t, te} = useI18n();

const humanize = (s: string) =>
  s
    .split(/[.\-_]|(?<=[a-z0-9])(?=[A-Z])/)
    .filter(Boolean)
    .map((w) => w[0].toUpperCase() + w.slice(1))
    .join(' ');
const say = (key: string, fallback: string) =>
  te(`PermissionsField.${key}`) ? t(`PermissionsField.${key}`) : humanize(fallback);
const actionLabel = (a: string) => say(`actions.${a}`, a);
const groupLabel = (g: string) => say(`groups.${g}`, g);
const sectionLabel = (s: Section) =>
  s.key
    ? te(`PermissionsField.groups.${s.key}`)
      ? t(`PermissionsField.groups.${s.key}`)
      : s.label
    : say('groups._other', 'other');
const itemLabel = (i: Section['items'][number]) =>
  te(`PermissionsField.permissions.${i.permission}`) ? t(`PermissionsField.permissions.${i.permission}`) : i.label;
const localeLabel = (l: string) => (te(`locales.${l}`) ? t(`locales.${l}`) : l.toUpperCase());

/**
 * Keeps a checkbox showing what is granted: ticked, half (`'some'`), or not. Set on every render rather than
 * bound, as a click ticks or unticks the box itself, which need not be what the grants then come to (a
 * half box becomes ticked; one a wildcard keeps ticked stays so), and an unchanged binding would not undo it.
 */
const vTri = {
  mounted: (el: HTMLInputElement, {value}: {value: State | boolean}) => tri(el, value),
  updated: (el: HTMLInputElement, {value}: {value: State | boolean}) => tri(el, value),
};
const tri = (el: HTMLInputElement, value: State | boolean) => {
  el.checked = value === 'all' || value === true;
  el.indeterminate = value === 'some';
};

// ---- grants ----

const grants = computed(() => new Set(Array.isArray(model.value) ? model.value : []));
const has = (p: string) => grants.value.has(p);
const set = (add: string[], remove: (g: string) => boolean = () => false) => {
  const next = [...grants.value].filter((g) => !remove(g));
  for (const p of add) if (!next.includes(p)) next.push(p);
  model.value = next;
};

/** Granted patterns (`models.*`) cover what they match, as JasmineUser::jCan reads them. */
const patterns = computed(() =>
  [...grants.value]
    .filter((g) => g.includes('*'))
    .map((g) => ({
      g,
      re: new RegExp(
        '^' +
          g
            .split('*')
            .map((s) => s.replace(/[.+?^${}()|[\]\\:]/g, '\\$&'))
            .join('.*') +
          '$',
      ),
    })),
);
const coveringPattern = (p: string) => patterns.value.find(({re}) => re.test(p))?.g ?? null;

const perLocale = (g: Grantable) => g.localized && props.options.locales.length > 1;
const ownedBy = (p: string) => (g: string) => g === p || g.startsWith(`${p}:`);

type State = 'all' | 'some' | 'none';

/** Granted in every locale, in some, or not at all. */
const state = (g: Grantable): State => {
  if (has(g.p) || coveringPattern(g.p)) return 'all';
  if (perLocale(g) && props.options.locales.some((l) => has(`${g.p}:${l}`))) return 'some';
  return 'none';
};

const toggle = (g: Grantable) => {
  if (state(g) === 'all') set([], ownedBy(g.p));
  else set([g.p], ownedBy(g.p));
};

const localeChecked = (p: string, l: string) => has(p) || has(`${p}:${l}`) || !!coveringPattern(`${p}:${l}`);

const toggleLocale = (p: string, l: string) => {
  // taking one locale out of "every locale" leaves the others granted one by one
  if (has(p))
    set(
      props.options.locales.filter((o) => o !== l).map((o) => `${p}:${o}`),
      (g) => g === p,
    );
  else if (has(`${p}:${l}`)) set([], (g) => g === `${p}:${l}`);
  else set([`${p}:${l}`]);
};

const stateOfAll = (list: Grantable[]): State => {
  const states = list.map(state);
  if (states.length && states.every((s) => s === 'all')) return 'all';
  return states.some((s) => s !== 'none') ? 'some' : 'none';
};

/** Grant every one of them in every locale, or, when they all are, none. */
const toggleAll = (list: Grantable[]) => {
  const remove = (g: string) => list.some(({p}) => ownedBy(p)(g));
  if (stateOfAll(list) === 'all') set([], remove);
  else
    set(
      list.map(({p}) => p),
      remove,
    );
};

const describe = (g: Grantable) => {
  const by = coveringPattern(g.p);
  if (by && !has(g.p)) return t('PermissionsField.granted_by', {p: by});
  if (state(g) === 'some')
    return props.options.locales
      .filter((l) => localeChecked(g.p, l))
      .map(localeLabel)
      .join(', ');
  return g.p;
};

/** A box a wildcard grant ticks cannot be unticked here: the wildcard has to go. */
const locked = (g: Grantable) => !has(g.p) && !!coveringPattern(g.p);

// ---- the matrix ----

const cell = (row: Row, a: string): Grantable => ({p: `${row.key}.${a}`, localized: row.localized.includes(a)});
const rowCells = (row: Row) => row.actions.map((a) => cell(row, a));
const columnCells = (rows: Row[], a: string) => rows.filter((r) => r.actions.includes(a)).map((r) => cell(r, a));
const groupCells = (rows: Row[]) => rows.flatMap(rowCells);

const canExpand = (row: Row) => row.localized.length > 0 && props.options.locales.length > 1;
const expanded = ref(new Set<string>());
const toggleExpanded = (key: string) => {
  const next = new Set(expanded.value);
  if (next.has(key)) next.delete(key);
  else next.add(key);
  expanded.value = next;
};

const search = ref('');
const matches = (...text: string[]) => {
  const q = search.value.trim().toLowerCase();
  return !q || text.join(' ').toLowerCase().includes(q);
};

const groups = computed(() => {
  const res: Array<{key: string; rows: Row[]; columns: string[]; hasExtra: boolean}> = [];
  for (const row of props.options.rows) {
    if (!matches(row.label, row.key, ...row.extra)) continue;
    let g = res.find((i) => i.key === row.group);
    if (!g) res.push((g = {key: row.group, rows: [], columns: [], hasExtra: false}));
    g.rows.push(row);
    g.hasExtra ||= row.extra.length > 0;
  }
  // only the standard columns some row of the group has, in their usual order
  for (const g of res) g.columns = props.options.actions.filter((a) => g.rows.some((r) => r.actions.includes(a)));
  return res;
});

// ---- the sections ----

const sectionItems = (s: Section): Grantable[] => s.items.map((i) => ({p: i.permission, localized: i.localized}));

const sections = computed(() =>
  props.options.sections
    .map((s) =>
      matches(sectionLabel(s), s.key) ? s : {...s, items: s.items.filter((i) => matches(itemLabel(i), i.permission))},
    )
    .filter((s) => s.items.length),
);

// ---- the rest ----

/** Grants with no box here: wildcards, and permissions no longer registered. */
const otherGrants = computed(() => {
  const known = new Set<string>();
  const add = (g: Grantable) => {
    known.add(g.p);
    if (g.localized) for (const l of props.options.locales) known.add(`${g.p}:${l}`);
  };
  for (const row of props.options.rows) rowCells(row).forEach(add);
  for (const s of props.options.sections) sectionItems(s).forEach(add);
  return [...grants.value].filter((g) => !known.has(g));
});

const removeGrant = (g: string) => set([], (o) => o === g);

const nothingShown = computed(() => !groups.value.length && !sections.value.length);
</script>

<template>
  <div :id="id" class="rounded-xl border bg-white" :class="invalid ? 'border-red-300' : 'border-gray-200'">
    <div class="flex flex-wrap items-center gap-3 border-b border-gray-200 p-3">
      <div class="relative grow sm:grow-0 sm:w-72">
        <svg
          class="pointer-events-none absolute inset-y-0 start-2.5 my-auto h-4 w-4 text-gray-400"
          viewBox="0 0 20 20"
          fill="currentColor"
          aria-hidden="true"
        >
          <path
            fill-rule="evenodd"
            d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.45 4.39l3.08 3.08a.75.75 0 1 1-1.06 1.06l-3.08-3.08A7 7 0 0 1 2 9Z"
            clip-rule="evenodd"
          />
        </svg>
        <input
          v-model="search"
          type="search"
          :placeholder="say('search', 'search')"
          :aria-label="say('search', 'search')"
          class="w-full rounded-lg border border-gray-200 py-1.5 ps-8 pe-3 text-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30"
        />
      </div>
      <span class="text-xs text-gray-500" v-text="t('PermissionsField.granted', {n: grants.size})" />
      <span
        v-if="options.locales.length > 1"
        class="ms-auto text-xs text-gray-500"
        v-text="say('locale_hint', 'locale_hint')"
      />
    </div>

    <!-- models and pages: a row each, a column per standard action, any other action at the end of its row -->
    <div v-if="groups.length" class="overflow-x-auto">
      <table class="w-full text-sm">
        <template v-for="group in groups" :key="group.key">
          <thead>
            <tr class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
              <th class="px-3 py-2 text-start font-semibold">
                <label class="inline-flex cursor-pointer items-center gap-2">
                  <input
                    type="checkbox"
                    class="h-4 w-4 cursor-pointer rounded accent-brand-500"
                    v-tri="stateOfAll(groupCells(group.rows))"
                    :aria-label="say('all', 'all') + ' · ' + groupLabel(group.key)"
                    @change="toggleAll(groupCells(group.rows))"
                  />
                  <span v-text="groupLabel(group.key)" />
                </label>
              </th>
              <th v-for="a in group.columns" :key="a" class="w-20 px-2 py-2 text-center font-semibold">
                <label class="inline-flex cursor-pointer flex-col items-center gap-1">
                  <span v-text="actionLabel(a)" />
                  <input
                    type="checkbox"
                    class="h-4 w-4 cursor-pointer rounded accent-brand-500"
                    v-tri="stateOfAll(columnCells(group.rows, a))"
                    :aria-label="say('all', 'all') + ' · ' + actionLabel(a)"
                    @change="toggleAll(columnCells(group.rows, a))"
                  />
                </label>
              </th>
              <th v-if="group.hasExtra" class="px-3 py-2 text-start font-semibold" v-text="say('more', 'more')" />
            </tr>
          </thead>
          <tbody>
            <template v-for="row in group.rows" :key="row.key">
              <tr class="border-t border-gray-100 hover:bg-gray-50/60">
                <td class="px-3 py-2">
                  <div class="flex items-center gap-2">
                    <input
                      type="checkbox"
                      class="h-4 w-4 cursor-pointer rounded accent-brand-500"
                      v-tri="stateOfAll(rowCells(row))"
                      :aria-label="say('all', 'all') + ' · ' + row.label"
                      @change="toggleAll(rowCells(row))"
                    />
                    <span class="font-medium text-gray-800" :title="row.key" v-text="row.label" />
                    <button
                      v-if="canExpand(row)"
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-800 cursor-pointer"
                      :aria-expanded="expanded.has(row.key)"
                      @click="toggleExpanded(row.key)"
                    >
                      <svg
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        class="h-3.5 w-3.5 transition-transform"
                        :class="expanded.has(row.key) ? 'rotate-90' : 'rtl:rotate-180'"
                        aria-hidden="true"
                      >
                        <path
                          fill-rule="evenodd"
                          d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z"
                          clip-rule="evenodd"
                        />
                      </svg>
                      {{ say('per_locale', 'per_locale') }}
                    </button>
                  </div>
                </td>
                <td v-for="a in group.columns" :key="a" class="px-2 py-2 text-center">
                  <input
                    v-if="row.actions.includes(a)"
                    type="checkbox"
                    class="h-4 w-4 cursor-pointer rounded accent-brand-500 disabled:cursor-not-allowed disabled:opacity-60"
                    v-tri="state(cell(row, a))"
                    :disabled="locked(cell(row, a))"
                    :title="describe(cell(row, a))"
                    :aria-label="row.label + ' · ' + actionLabel(a)"
                    @change="toggle(cell(row, a))"
                  />
                </td>
                <td v-if="group.hasExtra" class="px-3 py-2">
                  <div class="flex flex-wrap gap-x-3 gap-y-1">
                    <label
                      v-for="a in row.extra"
                      :key="a"
                      class="inline-flex cursor-pointer items-center gap-1.5 whitespace-nowrap text-xs text-gray-700"
                      :title="describe(cell(row, a))"
                    >
                      <input
                        type="checkbox"
                        class="h-3.5 w-3.5 cursor-pointer rounded accent-brand-500 disabled:cursor-not-allowed disabled:opacity-60"
                        v-tri="state(cell(row, a))"
                        :disabled="locked(cell(row, a))"
                        @change="toggle(cell(row, a))"
                      />
                      <span v-text="actionLabel(a)" />
                    </label>
                  </div>
                </td>
              </tr>
              <template v-if="canExpand(row) && expanded.has(row.key)">
                <tr v-for="l in options.locales" :key="l" class="bg-gray-50/70">
                  <td class="py-1.5 ps-12 pe-3 text-xs text-gray-600">
                    <span :lang="l" v-text="localeLabel(l)" />
                  </td>
                  <td v-for="a in group.columns" :key="a" class="px-2 py-1.5 text-center">
                    <input
                      v-if="row.localized.includes(a)"
                      type="checkbox"
                      class="h-3.5 w-3.5 cursor-pointer rounded accent-brand-500"
                      :class="{'opacity-50': has(cell(row, a).p)}"
                      v-tri="localeChecked(cell(row, a).p, l)"
                      :title="has(cell(row, a).p) ? say('all_locales', 'all_locales') : `${cell(row, a).p}:${l}`"
                      :aria-label="row.label + ' · ' + actionLabel(a) + ' · ' + localeLabel(l)"
                      @change="toggleLocale(cell(row, a).p, l)"
                    />
                  </td>
                  <td v-if="group.hasExtra" class="px-3 py-1.5">
                    <div class="flex flex-wrap gap-x-3 gap-y-1">
                      <label
                        v-for="a in row.extra.filter((e) => row.localized.includes(e))"
                        :key="a"
                        class="inline-flex cursor-pointer items-center gap-1.5 whitespace-nowrap text-xs text-gray-600"
                      >
                        <input
                          type="checkbox"
                          class="h-3.5 w-3.5 cursor-pointer rounded accent-brand-500"
                          :class="{'opacity-50': has(cell(row, a).p)}"
                          v-tri="localeChecked(cell(row, a).p, l)"
                          @change="toggleLocale(cell(row, a).p, l)"
                        />
                        <span v-text="actionLabel(a)" />
                      </label>
                    </div>
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
        </template>
      </table>
    </div>

    <!-- every other permission, under the first segment of its key -->
    <div
      v-if="sections.length"
      class="grid gap-3 p-3 sm:grid-cols-2 xl:grid-cols-3"
      :class="{'border-t border-gray-200': groups.length}"
    >
      <fieldset v-for="s in sections" :key="s.key" class="rounded-lg border border-gray-200">
        <legend class="sr-only" v-text="sectionLabel(s)" />
        <label
          class="flex cursor-pointer items-center gap-2 rounded-t-lg bg-gray-50 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500"
        >
          <input
            type="checkbox"
            class="h-4 w-4 cursor-pointer rounded accent-brand-500"
            v-tri="stateOfAll(sectionItems(s))"
            @change="toggleAll(sectionItems(s))"
          />
          <span v-text="sectionLabel(s)" />
        </label>
        <ul class="divide-y divide-gray-100">
          <li v-for="i in s.items" :key="i.permission" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-1.5">
            <label
              class="inline-flex grow cursor-pointer items-center gap-2 text-sm text-gray-800"
              :title="describe({p: i.permission, localized: i.localized})"
            >
              <input
                type="checkbox"
                class="h-4 w-4 cursor-pointer rounded accent-brand-500 disabled:cursor-not-allowed disabled:opacity-60"
                v-tri="state({p: i.permission, localized: i.localized})"
                :disabled="locked({p: i.permission, localized: i.localized})"
                @change="toggle({p: i.permission, localized: i.localized})"
              />
              <span v-text="itemLabel(i)" />
            </label>
            <span v-if="i.localized && options.locales.length > 1" class="inline-flex gap-1">
              <button
                v-for="l in options.locales"
                :key="l"
                type="button"
                class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase transition-colors cursor-pointer"
                :class="
                  localeChecked(i.permission, l)
                    ? has(i.permission)
                      ? 'bg-brand-500/50 text-white'
                      : 'bg-brand-500 text-white'
                    : 'bg-gray-100 text-gray-500 hover:bg-gray-200'
                "
                :aria-pressed="localeChecked(i.permission, l)"
                :title="localeLabel(l)"
                @click="toggleLocale(i.permission, l)"
                v-text="l"
              />
            </span>
          </li>
        </ul>
      </fieldset>
    </div>

    <p
      v-if="nothingShown"
      class="px-3 py-6 text-center text-sm text-gray-500"
      v-text="say('no_results', 'no_results')"
    />

    <div v-if="otherGrants.length" class="border-t border-gray-200 p-3">
      <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500" v-text="say('other', 'other')" />
      <div class="flex flex-wrap gap-2">
        <span
          v-for="g in otherGrants"
          :key="g"
          class="inline-flex items-center gap-1 rounded-full bg-gray-100 py-0.5 ps-2.5 pe-1 font-mono text-xs text-gray-700"
        >
          {{ g }}
          <button
            type="button"
            class="rounded-full p-0.5 text-gray-400 hover:bg-rose-50 hover:text-rose-600 cursor-pointer"
            :aria-label="say('remove', 'remove') + ' ' + g"
            @click="removeGrant(g)"
          >
            <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
              <path
                d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"
              />
            </svg>
          </button>
        </span>
      </div>
    </div>
  </div>
</template>
