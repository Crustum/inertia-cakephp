<?php
/**
 * Inertia panel element.
 *
 * Read-only visit inspector: the current Inertia page (component, url,
 * version, route, render source) plus its prop metadata and redacted values.
 * Server-rendered list+detail with the shared shell hooks (`data-dk-tab`,
 * `data-dk-search`, `data-dk-select`); no panel-specific JavaScript.
 * Values are redacted and bounded at collection time, mirroring the
 * DevTools entry builder redaction.
 *
 * @var \Crustum\DebugBar\View\AjaxView $this
 * @var array $request Request facts (kind, method, path, status, duration_ms, component, url, version, partial, reset, error_bag, redirect, devtools_id)
 * @var array $page Page facts (component, url, version, route, renderSource, componentPath)
 * @var array $props Prop metadata rows (path, shared, inertiaType, deferGroup, reset, once, live, mergeDirection, deepMerge, rescued, shareSource)
 * @var array $propValues Redacted prop values keyed by path
 * @var array $counts Totals and truncation flags
 * @var array $summary Badge counts
 */
use function Cake\Core\h;

$request = (array)($request ?? []);
$page = (array)($page ?? []);
$props = array_values((array)($props ?? []));
$propValues = (array)($propValues ?? []);
$counts = (array)($counts ?? []);

$kind = (string)($request['kind'] ?? 'other');
$component = (string)(($page['component'] ?? $request['component'] ?? '') ?? '');
$route = (array)($page['route'] ?? []);
$renderSource = $page['renderSource'] ?? null;
$partial = $request['partial'] ?? null;
$redirect = $request['redirect'] ?? null;
$truncated = !empty($counts['truncated']);
$omitted = (int)($counts['omitted'] ?? 0);
$propCount = count($props);

$segmentedTabClass = 'dk:relative dk:flex dk:min-w-0 dk:items-baseline dk:justify-center dk:gap-1.5 dk:whitespace-nowrap dk:rounded-md dk:border dk:border-transparent dk:bg-transparent dk:px-3 dk:py-1.5 dk:text-xs dk:font-semibold dk:text-zinc-500 dk:transition-[background-color,color,box-shadow] dk:hover:bg-white/60 dk:hover:text-zinc-950 dk:focus-visible:z-10 dk:focus-visible:outline-2 dk:focus-visible:outline-indigo-500 dk:aria-pressed:bg-white dk:aria-pressed:text-zinc-950 dk:aria-pressed:shadow-sm dk:aria-pressed:hover:bg-white dk:aria-pressed:hover:text-zinc-950 dk:aria-selected:bg-white dk:aria-selected:text-zinc-950 dk:aria-selected:shadow-sm dk:aria-selected:hover:bg-white dk:aria-selected:hover:text-zinc-950 dk:dark:text-zinc-400 dk:dark:hover:bg-zinc-800/70 dk:dark:hover:text-white dk:dark:aria-pressed:bg-zinc-800 dk:dark:aria-pressed:text-white dk:dark:aria-selected:bg-zinc-800 dk:dark:aria-selected:text-white';
$factGridClass = 'dk:min-w-0 dk:border-t-0 dk:bg-transparent dk:pt-0 dk:text-zinc-700 dk:dark:text-zinc-200 dk:grid dk:gap-x-6 dk:gap-y-3 dk:grid-cols-1 dk:@xs:grid-cols-2 dk:@2xl:grid-cols-4';
$factLabelClass = 'dk:bg-transparent dk:text-xs dk:font-medium dk:text-zinc-500 dk:dark:text-zinc-400';
$factValueClass = 'dk:min-w-0 dk:break-words dk:bg-transparent dk:text-sm dk:text-zinc-800 dk:dark:text-zinc-200 dk:truncate dk:font-semibold';
?>
<div data-dk-inertia-panel class="dk:lg:flex dk:lg:min-h-0 dk:lg:flex-1 dk:lg:flex-col">
    <script type="application/json" data-dk-selection-config>{"entry": "data-dk-inertia-prop-entry", "key": "data-dk-inertia-prop-key", "detail": "data-dk-inertia-prop-detail", "panel": "[data-dk-inertia-panel]", "paint": true}</script>
    <?php if ($component === '') : ?>
    <?= $this->element('Crustum/DebugBar.ui/empty_state', [
        'message' => 'No Inertia page in this request.',
        'success' => true,
    ]) ?>
    <?php else : ?>
    <?php if ($truncated) : ?>
    <p class="dk:text-xs dk:italic dk:text-zinc-500 dk:dark:text-zinc-400">
        Collection limit reached<?= $omitted > 0 ? ', ' . number_format($omitted) . ' entries omitted' : '' ?>.
    </p>
    <?php endif; ?>
    <div role="tablist" aria-label="Inertia sections" data-dk-detail-tabs="inertia" class="dk:border-b dk:border-zinc-200/90 dk:px-3 dk:py-2.5 dk:sm:px-4 dk:dark:border-zinc-800 dk:grid dk:grid-cols-1 dk:justify-items-center dk:gap-2">
        <div role="presentation" class="dk:min-w-0 dk:flex dk:rounded-lg dk:bg-zinc-100/70 dk:p-1 dk:dark:bg-zinc-900/70">
            <?php foreach ([
                'page' => ['Page', 'server'],
                'props' => ['Props (' . number_format($propCount) . ')', 'activity'],
            ] as $tabKey => [$tabLabel, $tabIcon]) : ?>
            <button
                type="button"
                role="tab"
                aria-selected="<?= $tabKey === 'page' ? 'true' : 'false' ?>"
                aria-label="<?= h($tabLabel) ?>"
                data-dk-tab="inertia:<?= h($tabKey) ?>"
                class="<?= h($segmentedTabClass) ?> dk:h-auto"
            >
                <?= $this->element('Crustum/DebugBar.ui/icon', ['name' => $tabIcon, 'size' => '3.5', 'class' => 'dk:sm:hidden']) ?>
                <span class="dk:hidden dk:sm:inline"><?= h($tabLabel) ?></span>
            </button>
            <?php endforeach; ?>
        </div>
    </div>

    <?php /* Page tab */ ?>
    <div data-dk-tab-panel="inertia:page">
        <div class="dk:p-3 dk:sm:p-4">
            <dl class="<?= h($factGridClass) ?>">
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Component</dt>
                    <dd title="<?= h($component) ?>" class="<?= h($factValueClass) ?> dk:font-mono"><?= h($component) ?></dd>
                </div>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Kind</dt>
                    <dd class="<?= h($factValueClass) ?>"><?= h($kind) ?></dd>
                </div>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Method</dt>
                    <dd class="<?= h($factValueClass) ?> dk:tabular-nums"><?= h((string)($request['method'] ?? '')) ?></dd>
                </div>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Status</dt>
                    <dd class="<?= h($factValueClass) ?> dk:tabular-nums"><?= number_format((int)($request['status'] ?? 0)) ?></dd>
                </div>
                <?php if (($page['url'] ?? null) !== null && (string)$page['url'] !== '') : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">URL</dt>
                    <dd title="<?= h((string)$page['url']) ?>" class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)$page['url']) ?></dd>
                </div>
                <?php endif; ?>
                <?php if (($page['version'] ?? null) !== null) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Version</dt>
                    <dd class="<?= h($factValueClass) ?> dk:font-mono dk:tabular-nums"><?= h((string)$page['version']) ?><?= array_key_exists('version_match', $request) && $request['version_match'] !== null ? ((bool)$request['version_match'] ? ' · match' : ' · mismatch') : '' ?></dd>
                </div>
                <?php endif; ?>
                <?php if (!empty($route['name']) || !empty($route['action'])) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Route</dt>
                    <dd class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)($route['name'] ?? $route['uri'] ?? '')) ?></dd>
                </div>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Action</dt>
                    <dd title="<?= h((string)($route['action'] ?? '')) ?>" class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)($route['action'] ?? '—')) ?></dd>
                </div>
                <?php endif; ?>
                <?php if (!empty($page['componentPath'])) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Component file</dt>
                    <dd class="dk:min-w-0">
                        <?= $this->element('Crustum/DebugBar.ui/source_ref', [
                            'file' => (string)$page['componentPath'],
                            'line' => null,
                            'short' => basename((string)$page['componentPath']),
                        ]) ?>
                    </dd>
                </div>
                <?php endif; ?>
                <?php if (is_array($renderSource) && !empty($renderSource['file'])) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Rendered at</dt>
                    <dd class="dk:min-w-0">
                        <?= $this->element('Crustum/DebugBar.ui/source_ref', [
                            'file' => (string)$renderSource['file'],
                            'line' => (int)($renderSource['line'] ?? 0),
                            'short' => basename((string)$renderSource['file']) . ':' . (int)($renderSource['line'] ?? 0),
                        ]) ?>
                    </dd>
                </div>
                <?php endif; ?>
                <?php $actionSource = $route['actionSource'] ?? null; ?>
                <?php if (is_array($actionSource) && !empty($actionSource['file'])) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Action source</dt>
                    <dd class="dk:min-w-0">
                        <?= $this->element('Crustum/DebugBar.ui/source_ref', [
                            'file' => (string)$actionSource['file'],
                            'line' => (int)($actionSource['line'] ?? 0),
                            'short' => basename((string)$actionSource['file']) . ':' . (int)($actionSource['line'] ?? 0),
                        ]) ?>
                    </dd>
                </div>
                <?php endif; ?>
                <?php if (is_array($partial)) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Partial component</dt>
                    <dd class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)($partial['component'] ?? '')) ?></dd>
                </div>
                <?php endif; ?>
                <?php if ($redirect !== null) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Redirect</dt>
                    <dd title="<?= h((string)$redirect) ?>" class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)$redirect) ?></dd>
                </div>
                <?php endif; ?>
                <?php if (!empty($request['reset'])) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Reset</dt>
                    <dd class="<?= h($factValueClass) ?> dk:font-mono"><?= h(implode(', ', (array)$request['reset'])) ?></dd>
                </div>
                <?php endif; ?>
                <?php if (!empty($request['error_bag'])) : ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Error bag</dt>
                    <dd class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)$request['error_bag']) ?></dd>
                </div>
                <?php endif; ?>
                <div class="dk:min-w-0 dk:bg-transparent">
                    <dt class="<?= h($factLabelClass) ?>">Duration</dt>
                    <dd class="<?= h($factValueClass) ?> dk:tabular-nums"><?= number_format((float)($request['duration_ms'] ?? 0.0), 1) ?> ms</dd>
                </div>
            </dl>
            <?php if (is_array($partial) && (!empty($partial['only']) || !empty($partial['except']))) : ?>
            <section class="dk:min-w-0 dk:mt-4">
                <h4 class="dk:mb-2 dk:text-sm dk:font-semibold">Partial reload</h4>
                <?= $this->element('Crustum/DebugBar.ui/debug_tree', [
                    'nodes' => [
                        'only' => $partial['only'] !== [] ? $partial['only'] : '—',
                        'except' => $partial['except'] !== [] ? $partial['except'] : '—',
                    ],
                ]) ?>
            </section>
            <?php endif; ?>
        </div>
    </div>

    <?php /* Props tab */ ?>
    <div data-dk-tab-panel="inertia:props" hidden>
        <?php if ($props === []) : ?>
        <?= $this->element('Crustum/DebugBar.ui/empty_state', ['message' => 'No prop metadata in this request.']) ?>
        <?php else : ?>
        <?php
        ob_start();
        ?>
        <div data-dk-inertia-props-summary class="dk:flex dk:items-start dk:justify-between dk:gap-3 dk:sm:gap-4">
            <div class="dk:min-w-0">
                <p class="dk:text-xs dk:font-bold dk:text-zinc-700 dk:dark:text-zinc-200">
                    <?= number_format($propCount) ?> <?= $propCount === 1 ? 'prop' : 'props' ?>
                    <span data-dk-inertia-props-visible-count data-dk-visible-count hidden class="dk:ml-1 dk:text-xs dk:font-medium dk:text-zinc-500 dk:dark:text-zinc-400"></span>
                </p>
            </div>
        </div>
        <?php
        $facetCounts = [];
        foreach ($props as $facetRow) {
            $facetRow = (array)$facetRow;
            foreach (explode(' ', (string)($facetRow['filter_group'] ?? 'plain')) as $token) {
                $token = trim($token);
                if ($token !== '') {
                    $facetCounts[$token] = ($facetCounts[$token] ?? 0) + 1;
                }
            }
        }
        $facetLabels = [
            'shared' => 'Shared',
            'deferred' => 'Deferred',
            'always' => 'Always',
            'once' => 'Once',
            'live' => 'Live',
            'merge' => 'Merge',
            'optional' => 'Optional',
            'scroll' => 'Scroll',
        ];
        ?>
        <div data-dk-inspector-list-controls class="dk:grid dk:items-start dk:gap-x-2 dk:gap-y-3<?= $propCount >= 5 ? ' dk:grid-cols-[minmax(0,1fr)_8.75rem]' : ' dk:grid-cols-1' ?>">
            <?php if ($propCount >= 5) : ?>
            <div class="dk:min-w-0">
                <label class="dk:relative dk:block dk:min-w-0">
                    <span class="dk:sr-only">Search props</span>
                    <input
                        data-dk-search="inertia-props"
                        type="search"
                        placeholder="Search paths or types"
                        aria-label="Search props"
                        autocomplete="off"
                        class="dk:h-9 dk:w-full dk:rounded-lg dk:border dk:border-zinc-200 dk:bg-white/70 dk:pr-3 dk:pl-8 dk:text-xs dk:outline-none dk:transition dk:placeholder:text-zinc-400 dk:focus:border-indigo-400 dk:focus:ring-2 dk:focus:ring-indigo-500/15 dk:dark:border-zinc-700 dk:dark:bg-zinc-900/70"
                    />
                    <?= $this->element('Crustum/DebugBar.ui/icon', ['name' => 'search', 'size' => '4', 'class' => 'dk:pointer-events-none dk:absolute dk:top-1/2 dk:left-2.5 dk:-translate-y-1/2 dk:text-zinc-400']) ?>
                </label>
            </div>
            <?php endif; ?>
            <div class="dk:min-w-0">
                <label class="dk:relative dk:block">
                    <span class="dk:sr-only">Filter props</span>
                    <select
                        data-dk-select="inertia-props-filter"
                        class="dk:h-9 dk:w-full dk:appearance-none dk:rounded-lg dk:border dk:border-zinc-200 dk:bg-white/70 dk:pr-8 dk:pl-3 dk:text-xs dk:font-semibold dk:outline-none dk:transition dk:focus:border-indigo-400 dk:focus:ring-2 dk:focus:ring-indigo-500/15 dk:dark:border-zinc-700 dk:dark:bg-zinc-900/70"
                    >
                        <option value="all">All (<?= number_format($propCount) ?>)</option>
                        <?php foreach ($facetLabels as $token => $label) : ?>
                        <?php if (!empty($facetCounts[$token])) : ?>
                        <option value="<?= h($token) ?>"><?= h($label) ?> (<?= number_format((int)$facetCounts[$token]) ?>)</option>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <?= $this->element('Crustum/DebugBar.ui/icon', ['name' => 'chevron-down', 'size' => '3.5', 'class' => 'dk:pointer-events-none dk:absolute dk:top-1/2 dk:right-2.5 dk:-translate-y-1/2 dk:text-zinc-400']) ?>
                </label>
            </div>
        </div>
        <?php
        $propsControls = (string)ob_get_clean();
        ob_start();
        ?>
        <div data-dk-inertia-props-list>
            <?php foreach ($props as $index => $row) :
                $row = (array)$row;
                $key = 'p-' . $index;
                $path = (string)($row['path'] ?? '');
                $type = $row['inertiaType'] ?? null;
                $isShared = !empty($row['shared']);
                $isDeferred = !empty($row['deferGroup']);
                $filterGroup = (string)($row['filter_group'] ?? 'plain');
                $badge = is_string($type) && $type !== '' ? ucfirst($type) : ($isShared ? 'Shared' : 'Prop');
                $preview = array_key_exists($path, $propValues) ? $propValues[$path] : null;
                $hasPreview = array_key_exists($path, $propValues);
                if (!$hasPreview) {
                    $valuePreview = '—';
                } elseif (is_array($preview)) {
                    $previewCount = count($preview);
                    $valuePreview = $previewCount === 0 ? 'empty' : number_format($previewCount) . ' ' . ($previewCount === 1 ? 'item' : 'items');
                } elseif (is_string($preview)) {
                    $valuePreview = mb_strlen($preview) > 32 ? mb_substr($preview, 0, 32) . '…' : $preview;
                } elseif (is_bool($preview)) {
                    $valuePreview = $preview ? 'true' : 'false';
                } elseif ($preview === null) {
                    $valuePreview = 'null';
                } elseif (is_scalar($preview)) {
                    $valuePreview = (string)$preview;
                } else {
                    $valuePreview = '[' . get_debug_type($preview) . ']';
                }
                $pressed = $index === 0;
                ?>
            <button
                type="button"
                data-dk-inertia-prop-entry
                data-dk-inertia-prop-key="<?= h($key) ?>"
                data-dk-filter-group="<?= h($filterGroup) ?>"
                data-dk-filter-attention="false"
                data-dk-search-text="<?= h(strtolower($path . ' ' . (string)$type)) ?>"
                title="<?= h($path) ?>"
                aria-pressed="<?= $pressed ? 'true' : 'false' ?>"
                class="dk:grid dk:h-auto dk:w-full dk:grid-cols-[minmax(0,1fr)_4.75rem] dk:items-start dk:gap-x-3 dk:gap-y-1.5 dk:px-3 dk:py-2.5 dk:text-left dk:transition-colors dk:focus-visible:relative dk:focus-visible:z-10 dk:focus-visible:outline-2 dk:focus-visible:outline-indigo-500 dk:sm:py-3<?= $pressed ? ' dk:bg-indigo-50/65 dk:dark:bg-indigo-950/20' : ' dk:hover:bg-zinc-50/80 dk:dark:hover:bg-zinc-900/60' ?>"
            >
                <span class="dk:min-w-0">
                    <span class="dk:flex dk:min-w-0 dk:items-baseline dk:gap-2">
                        <?= $this->element('Crustum/DebugBar.ui/inspector_operation_badge', [
                            'operation' => $badge,
                        ]) ?>
                    </span>
                    <span title="<?= h($path) ?>" class="dk:mt-1 dk:block dk:min-w-0 dk:break-words dk:text-xs dk:font-bold dk:leading-5 dk:text-zinc-800 dk:dark:text-zinc-200"><?= h($path) ?></span>
                    <?php if ($isDeferred) : ?>
                    <span class="dk:mt-1 dk:grid dk:min-w-0 dk:grid-cols-[4.75rem_minmax(0,1fr)] dk:gap-x-2 dk:gap-y-1 dk:text-xs dk:leading-4">
                        <span class="dk:font-semibold dk:text-zinc-400 dk:dark:text-zinc-500">Group</span>
                        <span class="dk:block dk:min-w-0 dk:truncate dk:font-semibold dk:text-zinc-600 dk:dark:text-zinc-300"><?= h((string)$row['deferGroup']) ?></span>
                    </span>
                    <?php endif; ?>
                </span>
                <span class="dk:text-right">
                    <span title="<?= h($hasPreview && is_scalar($preview) ? (string)$preview : $path) ?>" class="dk:block dk:min-w-0 dk:truncate dk:text-xs dk:font-semibold dk:text-zinc-500 dk:dark:text-zinc-400"><?= h($valuePreview) ?></span>
                </span>
            </button>
            <?php endforeach; ?>
        </div>
        <div data-dk-list-empty hidden>
            <?= $this->element('Crustum/DebugBar.ui/empty_state', ['message' => 'No props match these controls.']) ?>
        </div>
        <?php
        $propsList = (string)ob_get_clean();
        ob_start();
        ?>
        <div data-dk-detail-pane class="dk:min-w-0 dk:@container">
            <div data-dk-detail-empty class="dk:min-w-0 dk:p-3 dk:sm:p-4" hidden>Choose a prop to inspect its metadata.</div>
            <?php foreach ($props as $index => $row) :
                $row = (array)$row;
                $key = 'p-' . $index;
                $path = (string)($row['path'] ?? '');
                $flags = [];
                foreach (['shared', 'reset', 'once', 'live', 'deepMerge', 'rescued'] as $flag) {
                    if (!empty($row[$flag])) {
                        $flags[$flag] = true;
                    }
                }
                if (!empty($row['mergeDirection'])) {
                    $flags['merge:' . (string)$row['mergeDirection']] = true;
                }
                if (!empty($row['deferGroup'])) {
                    $flags['defer:' . (string)$row['deferGroup']] = true;
                }
                $value = $propValues[$path] ?? null;
                $hasValue = array_key_exists($path, $propValues);
                $shareSource = $row['shareSource'] ?? null;
                ?>
            <section
                data-dk-inertia-prop-detail="<?= h($key) ?>"
                aria-label="Selected prop details"
                <?= $index === 0 ? '' : 'hidden' ?>
            >
                <div class="dk:flex dk:flex-col">
                    <header class="dk:border-b dk:border-zinc-200/90 dk:p-3 dk:sm:p-4 dk:dark:border-zinc-800">
                        <h3 class="dk:flex dk:min-w-0 dk:flex-nowrap dk:items-center dk:gap-2 dk:overflow-hidden">
                            <?= $this->element('Crustum/DebugBar.ui/inspector_operation_badge', [
                                'operation' => is_string($row['inertiaType'] ?? null) && $row['inertiaType'] !== '' ? ucfirst((string)$row['inertiaType']) : 'Prop',
                            ]) ?>
                            <span title="<?= h($path) ?>" class="dk:min-w-0 dk:truncate dk:text-xs dk:font-bold dk:leading-5 dk:text-zinc-700 dk:dark:text-zinc-200"><?= h($path) ?></span>
                        </h3>
                    </header>
                    <div class="dk:p-3 dk:sm:p-4">
                        <dl class="<?= h($factGridClass) ?>">
                            <div class="dk:min-w-0 dk:bg-transparent">
                                <dt class="<?= h($factLabelClass) ?>">Source</dt>
                                <dd class="<?= h($factValueClass) ?>"><?= !empty($row['shared']) ? 'shared' : 'render' ?></dd>
                            </div>
                            <?php if (!empty($row['inertiaType'])) : ?>
                            <div class="dk:min-w-0 dk:bg-transparent">
                                <dt class="<?= h($factLabelClass) ?>">Type</dt>
                                <dd class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)$row['inertiaType']) ?></dd>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($row['deferGroup'])) : ?>
                            <div class="dk:min-w-0 dk:bg-transparent">
                                <dt class="<?= h($factLabelClass) ?>">Defer group</dt>
                                <dd class="<?= h($factValueClass) ?> dk:font-mono"><?= h((string)$row['deferGroup']) ?></dd>
                            </div>
                            <?php endif; ?>
                            <?php if (is_array($shareSource) && !empty($shareSource['file'])) : ?>
                            <div class="dk:min-w-0 dk:bg-transparent">
                                <dt class="<?= h($factLabelClass) ?>">Shared at</dt>
                                <dd class="dk:min-w-0">
                                    <?= $this->element('Crustum/DebugBar.ui/source_ref', [
                                        'file' => (string)$shareSource['file'],
                                        'line' => (int)($shareSource['line'] ?? 0),
                                        'short' => basename((string)$shareSource['file']) . ':' . (int)($shareSource['line'] ?? 0),
                                    ]) ?>
                                </dd>
                            </div>
                            <?php endif; ?>
                        </dl>
                        <?php if ($flags !== []) : ?>
                        <section class="dk:min-w-0 dk:mt-4">
                            <h4 class="dk:mb-2 dk:text-sm dk:font-semibold">Flags</h4>
                            <?= $this->element('Crustum/DebugBar.ui/debug_tree', ['nodes' => $flags]) ?>
                        </section>
                        <?php endif; ?>
                        <?php if ($hasValue) : ?>
                        <section class="dk:min-w-0 dk:mt-4">
                            <h4 class="dk:mb-2 dk:text-sm dk:font-semibold">Value (redacted)</h4>
                            <div data-dk-tree-scope>
                            <?= $this->element('Crustum/DebugBar.ui/tree_filter', [
                                'label' => 'Search prop value',
                                'placeholder' => 'Search keys and values',
                            ]) ?>
                            <?= $this->element('Crustum/DebugBar.ui/debug_tree', [
                                'nodes' => is_array($value) ? $value : ['value' => $value],
                                'openDepth' => 3,
                            ]) ?>
                            </div>
                        </section>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
            <?php endforeach; ?>
        </div>
        <?php
        $propsDetail = (string)ob_get_clean();
        ?>
        <div data-dk-inertia-props data-dk-active-filter="all">
        <?= $this->element('Crustum/DebugBar.ui/inspector_workspace', [
            'mode' => 'split',
            'frame' => 'top',
            'list' => $this->element('Crustum/DebugBar.ui/inspector_list_panel', [
                'controls' => $propsControls,
                'body' => $propsList,
            ]),
            'detail' => $propsDetail,
        ]) ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
