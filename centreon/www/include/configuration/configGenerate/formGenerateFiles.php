<?php
/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

if (! isset($centreon)) {
    exit();
}

require_once _CENTREON_PATH_ . '/www/include/common/common-Func.php';

if (! $centreon->user->admin && $centreon->user->access->checkAction('generate_cfg') === 0) {
    require_once _CENTREON_PATH_ . 'www/include/core/errors/alt_error.php';

    return null;
}

// Get Poller List
$acl = $centreon->user->access;
$tab_nagios_server = $acl->getPollerAclConf(['get_row' => 'name', 'order' => ['name'], 'keys' => ['id'], 'conditions' => ['ns_activate' => 1]]);
// Sort the list of poller server
$pollersFromUrl = $_GET['poller'] ?? '';
$pollersId = explode(',', $pollersFromUrl);
$selectedPollers = [];

foreach ($tab_nagios_server as $key => $name) {
    if (in_array($key, $pollersId)) {
        $selectedPollers[] = ['id' => $key, 'text' => $name];
    }
}

// Form begin
$form = new HTML_QuickFormCustom('Form', 'post', '?p=' . $p);

$form->addElement('checkbox', 'debug', _('Run monitoring engine debug (-v)'), null, ['id' => 'ndebug']);
$form->addElement('checkbox', 'gen', _('Generate Configuration Files'), null, ['id' => 'ngen']);
$form->addElement('checkbox', 'move', _('Move Export Files'), null, ['id' => 'nmove']);
$form->addElement('checkbox', 'restart', _('Restart Monitoring Engine'), null, ['id' => 'nrestart']);
$form->addElement('checkbox', 'postcmd', _('Post generation command'), null, ['id' => 'npostcmd']);
$form->addElement(
    'select',
    'restart_mode',
    _('Method'),
    [2 => _('Restart'), 1 => _('Reload')],
    ['id' => 'nrestart_mode', 'style' => 'width: 220px;']
);
$form->setDefaults(['debug' => '1', 'gen' => '1', 'restart_mode' => '1']);

// Add multiselect for pollers
$route = './include/common/webServices/rest/internal.php?object=centreon_configuration_poller&action=list';
$attrPoller = ['datasourceOrigin' => 'ajax', 'allowClear' => true, 'availableDatasetRoute' => $route, 'multiple' => true];
$form->addElement('select2', 'nhost', _('Pollers'), ['class' => 'required'], $attrPoller);
$form->addRule('nhost', _('You need to select a least one polling instance.'), 'required', null, 'client');

$redirect = $form->addElement('hidden', 'o');
$redirect->setValue($o);

// Smarty template initialization
$tpl = SmartyBC::createSmartyTemplate($path);
$csrfToken = createCSRFToken();

$tpl->assign('csrfToken', $csrfToken);

$sub = $form->addElement(
    'button',
    'submit',
    _('Export'),
    ['id' => 'exportBtn', 'onClick' => 'generationProcess();', 'class' => 'btc bt_success']
);
$msg = null;
$stdout = null;

$tpl->assign('noPollerSelectedLabel', _('Compulsory Poller'));
$tpl->assign('consoleLabel', _('Console'));
$tpl->assign('darkTheme', $centreon->user->getTheme() === 'dark');
$tpl->assign(
    'helpattr',
    'TITLE, "' . _('Help') . '", CLOSEBTN, true, FIX, [this, 0, 5], BGCOLOR, "#ffff99", BORDERCOLOR, '
    . '"orange", TITLEFONTCOLOR, "black", TITLEBGCOLOR, "orange", CLOSEBTNCOLORS, ["","black", "white", "red"], '
    . 'WIDTH, -300, SHADOW, true, TEXTALIGN, "justify"'
);

include_once 'help.php';

$helptext = '';
foreach ($help as $key => $text) {
    $helptext .= '<span style="display:none" id="help:' . $key . '">' . $text . '</span>' . "\n";
}
$tpl->assign('helptext', $helptext);
// Apply a template definition
$renderer = new HTML_QuickForm_Renderer_ArraySmarty($tpl);
$renderer->setRequiredTemplate('{$label}&nbsp;<font color="red" size="1">*</font>');
$renderer->setErrorTemplate('<font color="red">{$error}</font><br />{$html}');
$form->accept($renderer);
$tpl->assign('form', $renderer->toArray());
$tpl->assign('o', $o);

$tpl->display('formGenerateFiles.ihtml');

?>
<script type='text/javascript'>
    var initPollers = '<?php echo json_encode($selectedPollers); ?>';
    var selectedPoller;
    var debugOption;
    var generateOption;
    var moveOption;
    var restartOption;
    var restartMode;
    var exportBtn;
    var steps = new Array();
    var stepProgress;
    var curProgress;
    var postcmdOption;

    var tooltip = new CentreonToolTip();
    var svg = "<?php displaySvg('www/img/icons/question.svg', 'var(--help-tool-tip-icon-fill-color)', 18, 18); ?>"
    tooltip.setSource(svg);
    var session_id = "<?php echo session_id(); ?>";
    tooltip.render();
    var msgTab = new Array();

    msgTab['abort'] = "<?php echo addslashes(_('Aborted.')); ?>";
    msgTab['noPoller'] = "<?php echo addslashes(_('No poller selected')); ?>";
    msgTab['running'] = "<?php echo addslashes(_('in progress')); ?>";
    msgTab['waiting'] = "<?php echo addslashes(_('waiting')); ?>";
    msgTab['notRun'] = "<?php echo addslashes(_('not run')); ?>";
    msgTab['success'] = "<?php echo addslashes(_('success')); ?>";
    msgTab['warning'] = "<?php echo addslashes(_('warning')); ?>";
    msgTab['failed'] = "<?php echo addslashes(_('failed')); ?>";
    msgTab['all'] = "<?php echo addslashes(_('All')); ?>";
    msgTab['searchPoller'] = "<?php echo addslashes(_('Search a poller')); ?>";
    msgTab['clearField'] = "<?php echo addslashes(_('Clear field')); ?>";
    msgTab['noPollerFound'] = "<?php echo addslashes(_('No poller')); ?>";
    msgTab['reload'] = "<?php echo addslashes(_('Reload')); ?>";
    msgTab['restartStep'] = "<?php echo addslashes(_('Restart')); ?>";
    msgTab['moveStep'] = "<?php echo addslashes(_('Move files')); ?>";
    msgTab['ldapStep'] = "<?php echo addslashes(_('LDAP synchronization')); ?>";
    msgTab['ldapSynced'] = "<?php echo addslashes(_('LDAP contact groups refreshed')); ?>";
    msgTab['postcmdStep'] = "<?php echo addslashes(_('Post generation command')); ?>";
    msgTab['commandsFailed'] = "<?php echo addslashes(_('%d command(s) in error out of %d')); ?>";
    msgTab['noPostCommand'] = "<?php echo addslashes(_('No post generation command configured for the selected pollers')); ?>";
    msgTab['filesMovedFor'] = "<?php echo addslashes(_('Files moved for: %s')); ?>";
    msgTab['signalSentTo'] = "<?php echo addslashes(_('Signal sent to: %s')); ?>";
    msgTab['engineCheck'] = "<?php echo addslashes(_('Engine check: %d error(s), %d warning(s)')); ?>";
    msgTab['pollersDone'] = "<?php echo addslashes(_('%d poller(s) in %s s')); ?>";
    msgTab['pollersFailed'] = "<?php echo addslashes(_('%d poller(s) in error out of %d')); ?>";
    msgTab['notAllowed'] = "<?php echo addslashes(_('You are not allowed to generate configuration')); ?>";
    msgTab['requestFailed'] = "<?php echo addslashes(_('Request failed')); ?>";

    jQuery(function () {

        $('#progress_bar').progressbar({
            value: 0
        }).removeClass('ui-corner-all');

        var pollers = JSON.parse(initPollers);
        for (var i = 0; i < pollers.length; i++) {
            jQuery('#nhost').append(
                '<option value="' + pollers[i].id + '" selected>' + pollers[i].text + '</option>'
            );
        }
        jQuery('#nhost').trigger('change');
    });

    /**
     * Next step
     *
     * @returns void
     */
    function nextStep() {
        var func = window[steps.shift()];
        if (typeof(func) === 'function') {
            func();
        } else {
            // no more step
            showSummary("<font color='green'>OK</font>", msgTab['pollersDone']
                .replace('%d', selectedPoller.split(',').length)
                .replace('%s', ((Date.now() - exportStartTime) / 1000).toFixed(1)));
            exportBtn.disabled = false;
        }
    }

    /**
     * Result of the whole export, above the counters.
     */
    var exportStartTime = 0;
    var abortReason = '';

    function showSummary(statusHtml, message) {
        $('#exportSummary').html('<b>' + statusHtml + '</b> ' + escapeHtml(message));
    }

    /**
     * Display error if no poller is selected
     *
     * @returns boolean
     */
    function checkSelectedPoller() {
        var countSelectedPoller = jQuery('#nhost').next('span').find('.select2-selection__choice').length;
        if (countSelectedPoller > 0) {
            jQuery('#noSelectedPoller').hide();
            jQuery('#noSelectedPoller').next('br').remove();
            return true;
        } else {
            jQuery('#noSelectedPoller').show();
            if (!jQuery('#noSelectedPoller').next('br').length) {
                jQuery('#noSelectedPoller').after('<br>');
            }
            return false;
        }
    }

    /**
     * Generation process
     *
     * @return void
     */
    function generationProcess() {
        if (!checkSelectedPoller()) {
            return null;
        }
        curProgress = 0;
        stepProgress = 0;
        updateProgress();
        cleanErrorPhp();
        document.getElementById('console').style.visibility = 'visible';
        exportStartTime = Date.now();
        abortReason = '';
        $('#progress_bar').removeClass('exportFailed');
        $('#exportSummary').html('');
        $('#consoleDetails').html("");
        initEnvironment();
        if (selectedPoller !== "-1") {
            initPollerExport();
            nextStep();
        }
    }

    /**
     * Initializes generation options
     */
    function initEnvironment() {
        selectedPoller = jQuery('#nhost').val().join(',');
        debugOption = document.getElementById('ndebug').checked;
        generateOption = document.getElementById('ngen').checked;
        if (generateOption) {
            steps.push("generateFiles");
        }
        moveOption = document.getElementById('nmove').checked;
        if (moveOption) {
            steps.push("moveFiles");
        }
        restartOption = document.getElementById('nrestart').checked;
        if (restartOption) {
            steps.push("restartPollers");
        }
        restartMode = document.getElementById('nrestart_mode').value;
        postcmdOption = 0;
        if (document.getElementById('npostcmd')) {
            postcmdOption = document.getElementById('npostcmd').checked;
        }
        if (postcmdOption) {
            steps.push("executeCommand");
        }
        stepProgress = 100 / steps.length;
        curProgress = 0;
        exportBtn = document.getElementById('exportBtn');
        exportBtn.disabled = true;
        if (selectedPoller == "-1") {
            abortReason = msgTab['noPoller'];
            abortProgress();
            return null;
        }
    }

    /**
     * Generate files: one call per poller, one after the other, so that each call
     * stays short. A poller in error does not stop the others; the next steps are
     * only run when every poller was generated.
     */
    /**
     * Rows of the result list, all waiting: one per poller to generate, then one for the
     * restart step.
     */
    function initPollerExport() {
        exportPollers = [];
        if (steps.indexOf('generateFiles') !== -1) {
            exportPollers = selectedPoller.split(',').map(function (pollerId) {
                return {
                    id: pollerId,
                    name: jQuery('#nhost option[value="' + pollerId + '"]').text() || pollerId,
                    state: 'waiting'
                };
            });
            exportPollers.unshift({name: msgTab['ldapStep'], isStep: 'syncLdap', state: 'waiting'});
        }
        var pollerNames = jQuery('#nhost option:selected').map(function () {
            return jQuery(this).text();
        }).get();
        if (steps.indexOf('moveFiles') !== -1) {
            exportPollers.push({
                name: msgTab['moveStep'], isStep: 'moveFiles', state: 'waiting', pollerNames: pollerNames
            });
        }
        if (steps.indexOf('restartPollers') !== -1) {
            exportPollers.push({
                name: restartLabel(), isStep: 'restartPollers', state: 'waiting', pollerNames: pollerNames
            });
        }
        if (steps.indexOf('executeCommand') !== -1) {
            exportPollers.push({
                name: msgTab['postcmdStep'], isStep: 'executeCommand', state: 'waiting', pollerNames: pollerNames
            });
        }
        exportFilter = null;
        exportSearch = '';
        exportSelected = 0;
        exportFollowRunning = true;
        if (exportPollers.length) {
            $('#consoleDetails').html('<div id="pollerExport"></div>');
            renderPollerExport();
        }
    }

    /**
     * Marks the row of a step (move, restart) as running; returns the function that shows its result.
     * The server runs these steps for every poller in one call, so they have one row each.
     */
    function startStepRow(step) {
        var start = Date.now();
        var row = exportPollers.filter(function (poller) {
            return poller.isStep === step;
        })[0];
        row.state = 'running';
        followRow(row);
        renderPollerExport();
        return function (failed, error, outputHtml) {
            row.seconds = ((Date.now() - start) / 1000).toFixed(1);
            row.state = failed ? 'nok' : 'ok';
            row.error = error;
            row.outputHtml = outputHtml;
            renderPollerExport();
        };
    }

    function generateFiles() {
        var queue = selectedPoller.split(',');
        var pollerCount = queue.length;
        var pollerStep = stepProgress / pollerCount;
        var failedCount = 0;
        var doneCount = 0;
        function seconds(since) {
            return ((Date.now() - since) / 1000).toFixed(1);
        }

        function generateNextPoller() {
            if (queue.length === 0) {
                if (failedCount > 0) {
                    abortReason = msgTab['pollersFailed'].replace('%d', failedCount).replace('%d', pollerCount);
                    abortProgress();
                    return;
                }
                nextStep();
                return;
            }
            queue.shift();
            var poller = exportPollers.filter(function (row) {
                return !row.isStep;
            })[doneCount];
            var pollerStart = Date.now();
            poller.state = 'running';
            followRow(poller);
            renderPollerExport();

            function storeResult(data, failed, error) {
                poller.seconds = seconds(pollerStart);
                poller.error = error;
                if (data) {
                    var debug = jQuery('<div>').html(data.find('debug').text());
                    var output = debug.find('div[id^="debug_"]').first();
                    if (output.length) {
                        poller.engineHtml = output.html();
                        var totals = output.text();
                        var errors = totals.match(/Total Errors:\s*(\d+)/);
                        var warnings = totals.match(/Total Warnings:\s*(\d+)/);
                        poller.engineErrors = errors ? +errors[1] : null;
                        poller.engineWarnings = warnings ? +warnings[1] : null;
                    }
                    displayPhpErrorMsg('generate', data);
                }
                if (failed) {
                    poller.state = 'nok';
                } else if (poller.engineWarnings) {
                    poller.state = 'warn';
                } else {
                    poller.state = 'ok';
                }
            }

            jQuery.ajax({
                url: './include/configuration/configGenerate/xml/generateFiles.php',
                type: 'POST',
                dataType: "xml",
                data: {
                    poller: poller.id,
                    debug: debugOption,
                    generate: generateOption
                },
                success: function (data) {
                    data = $(data);
                    var failed = isError(data) == "1";
                    if (failed) {
                        failedCount++;
                    }
                    storeResult(data, failed, data.find('error').text());
                },
                error: function (jqXHR) {
                    failedCount++;
                    if (jqXHR.responseXML) {
                        var data = $(jqXHR.responseXML);
                        storeResult(data, true, data.find('error').text());
                    } else {
                        storeResult(null, true, jqXHR.status === 403 ? msgTab['notAllowed'] : msgTab['requestFailed']);
                    }
                },
                complete: function () {
                    doneCount++;
                    curProgress += pollerStep;
                    $('#progress_bar').progressbar('value', Math.min(curProgress, 100));
                    $('#progressPct').html(Math.round(Math.min(curProgress, 100)) + "%");
                    renderPollerExport();
                    generateNextPoller();
                }
            });
        }


        // The LDAP contact groups are refreshed once for the whole export, before the first poller.
        var showSyncResult = startStepRow('syncLdap');
        jQuery.ajax({
            url: './include/configuration/configGenerate/xml/syncLdapContactGroups.php',
            type: 'POST',
            dataType: 'xml',
            success: function (data) {
                data = $(data);
                if (isError(data) == "1") {
                    abortReason = data.find('error').text();
                    showSyncResult(true, abortReason);
                    abortProgress();
                    return;
                }
                // The refresh goes on when an LDAP server or a group fails: its messages are warnings.
                var messages = data.find('message').map(function () {
                    return '<div class="exportSummary"><font color="orange">' + escapeHtml(jQuery(this).text())
                        + '</font></div>';
                }).get();
                var info = data.find('info').text() || msgTab['ldapSynced'];
                showSyncResult(false, '', '<div class="exportSummary">' + escapeHtml(info) + '</div>'
                    + messages.join(''));
                if (messages.length) {
                    exportPollers[0].state = 'warn';
                    renderPollerExport();
                }
                generateNextPoller();
            },
            error: function (jqXHR) {
                abortReason = jqXHR.status === 403 ? msgTab['notAllowed'] : msgTab['requestFailed'];
                showSyncResult(true, abortReason);
                abortProgress();
            }
        });
    }

    /**
     * Poller results: counters (also a filter) and a search field, then the list of pollers
     * with the detail of the selected one.
     */
    var exportPollers = [];
    var exportFilter = null;
    var exportSearch = '';
    var exportSelected = 0;
    // The selection follows the running row until the user selects a row themselves.
    var exportFollowRunning = true;

    function followRow(row) {
        if (exportFollowRunning) {
            exportSelected = exportPollers.indexOf(row);
        }
    }
    var exportIcons = {
        ok: 'ico-check-circle-outlined',
        warn: 'ico-warning-triangle-outlined',
        nok: 'ico-close-circle-outlined',
        running: 'ico-sablier-outlined',
        waiting: 'ico-clock-outlined',
        skipped: 'ico-remove-circle-small'
    };
    var exportLabels = {
        ok: msgTab['success'],
        warn: msgTab['warning'],
        nok: msgTab['failed'],
        running: msgTab['running'],
        waiting: msgTab['waiting'],
        skipped: msgTab['notRun']
    };

    function statusIcon(state) {
        return '<svg class="statusIcon" width="24" height="24" aria-hidden="true"><use href="#'
            + exportIcons[state] + '" /></svg>';
    }

    function renderPollerExport() {
        var target = jQuery('#pollerExport');
        if (!target.length) {
            return;
        }
        // The counters count every row: the pollers and the restart step.
        var counts = {};
        exportPollers.forEach(function (poller) {
            counts[poller.state] = (counts[poller.state] || 0) + 1;
        });
        var html = '<div class="exportCounters"><span class="exportCounter' + (exportFilter === null ? ' on' : '')
            + '" data-state="">' + escapeHtml(msgTab['all']) + ' <b>' + exportPollers.length + '</b></span>';
        ['ok', 'warn', 'nok', 'running', 'waiting', 'skipped'].forEach(function (state) {
            if (counts[state]) {
                html += '<span class="exportCounter k-' + state + (exportFilter === state ? ' on' : '')
                    + '" data-state="' + state + '"><b><span class="counterIcon">' + statusIcon(state) + '</span>'
                    + counts[state] + '</b><span class="counterLabel">' + escapeHtml(exportLabels[state]) + '</span></span>';
            }
        });
        html += '<span class="exportSearchBox"><input class="exportSearch" placeholder="'
            + escapeHtml(msgTab['searchPoller']) + '" value="' + escapeHtml(exportSearch) + '">'
            + '<span class="clearAllSelect2 exportClearSearch" title="' + escapeHtml(msgTab['clearField']) + '">'
            + '<img src="./img/icons/circle-cross.png" class="ico-14" alt="' + escapeHtml(msgTab['clearField'])
            + '"></span></span></div>';

        var visible = [];
        exportPollers.forEach(function (poller, index) {
            if ((exportFilter === null || poller.state === exportFilter)
                && poller.name.toLowerCase().indexOf(exportSearch.toLowerCase()) !== -1) {
                visible.push(index);
            }
        });
        if (visible.indexOf(exportSelected) === -1 && visible.length) {
            exportSelected = visible[0];
        }

        html += '<div class="exportTabs"><div class="exportTabList">';
        visible.forEach(function (index) {
            var poller = exportPollers[index];
            html += '<div class="exportTab k-' + poller.state + (index === exportSelected ? ' exportTabActive' : '')
                + '" data-index="' + index + '"><span class="exportTabIcon">' + statusIcon(poller.state) + '</span>'
                + escapeHtml(poller.name) + '<span class="exportDuration">'
                + escapeHtml(pollerDurationLabel(poller))
                + '</span></div>';
        });
        html += '</div><div class="exportTabPanel">'
            + (visible.length ? pollerDetailHtml(exportPollers[exportSelected])
                : '<span class="exportMuted">' + escapeHtml(msgTab['noPollerFound']) + '</span>')
            + '</div></div>';

        var list = target.find('.exportTabList');
        var scrollTop = list.length ? list.scrollTop() : 0;
        var searchHadFocus = target.find('.exportSearch').is(':focus');
        target.html(html);
        target.find('.exportTabList').scrollTop(scrollTop);
        if (searchHadFocus) {
            var input = target.find('.exportSearch').focus().get(0);
            input.setSelectionRange(exportSearch.length, exportSearch.length);
        }

        target.find('.exportCounter').on('click', function () {
            var state = jQuery(this).attr('data-state');
            exportFilter = state === '' ? null : state;
            renderPollerExport();
        });
        target.find('.exportSearch').on('input', function () {
            exportSearch = this.value;
            renderPollerExport();
        });
        target.find('.exportClearSearch').on('click', function () {
            if (exportSearch === '') {
                return;
            }
            exportSearch = '';
            renderPollerExport();
            jQuery('#pollerExport .exportSearch').focus();
        });
        target.find('.exportTab').on('click', function () {
            exportSelected = +jQuery(this).attr('data-index');
            exportFollowRunning = false;
            renderPollerExport();
        });
    }

    function restartLabel() {
        return restartMode == 2 ? msgTab['restartStep'] : msgTab['reload'];
    }

    function pollerDurationLabel(poller) {
        return poller.seconds ? poller.seconds + ' s' : exportLabels[poller.state];
    }

    function stepStatusHtml(state) {
        return {
            ok: "<font color='green'>OK</font>",
            warn: "<font color='orange'>OK</font>",
            nok: "<font color='red'>NOK</font>"
        }[state] || '<span class="exportMuted">' + escapeHtml(exportLabels[state]) + '</span>';
    }

    function pollerDetailHtml(poller) {
        var statusHtml = stepStatusHtml(poller.state);
        var html = '<h4>' + escapeHtml(poller.name) + ' &nbsp;<b>' + statusHtml + '</b>'
            + (poller.seconds ? ' <span class="exportMuted">(' + poller.seconds + ' s)</span>' : '') + '</h4>';
        if (poller.outputHtml) {
            html += poller.outputHtml;
        } else if (poller.isStep && poller.state === 'ok') {
            var summary = poller.isStep === 'moveFiles' ? msgTab['filesMovedFor'] : msgTab['signalSentTo'];
            html += '<div class="exportSummary">' + escapeHtml(summary.replace('%s', poller.pollerNames.join(', ')))
                + '</div>';
        }
        if (poller.error) {
            html += "<div class='exportSummary'><font color='red'>" + escapeHtml(poller.error) + '</font></div>';
        }
        if (poller.engineErrors !== undefined && poller.engineErrors !== null) {
            var color = poller.engineErrors ? 'red' : (poller.engineWarnings ? 'orange' : 'green');
            html += "<div class='exportSummary'><font color='" + color + "'>"
                + escapeHtml(msgTab['engineCheck'].replace('%d', poller.engineErrors)
                    .replace('%d', poller.engineWarnings || 0)) + '</font></div>';
        }
        if (poller.engineHtml) {
            html += '<div class="exportEngineOutput">' + poller.engineHtml + '</div>';
        }
        return html;
    }

    function escapeHtml(text) {
        return jQuery('<span>').text(text).html();
    }

    /**
     * Move files
     */
    function moveFiles() {
        var showMoveResult = startStepRow('moveFiles');
        jQuery.ajax({
            url: './include/configuration/configGenerate/xml/moveFiles.php',
            type: 'POST',
            dataType: "xml",
            data: {
                poller: selectedPoller
            },
            success: function (data) {
                data = $(data);
                displayPhpErrorMsg('move', data);
                if (isError(data) == "1") {
                    showMoveResult(true, data.find('error').text());
                    abortReason = data.find('error').text();
                    abortProgress();
                    return null;
                }
                showMoveResult(false, '');
                updateProgress();
                nextStep();
            },
            error: function (jqXHR) {
                showMoveResult(true, jqXHR.status === 403
                    ? 'You are not allowed to move the configuration files' : msgTab['requestFailed']);
                displayDenied(jqXHR, 'move', 'You are not allowed to move the configuration files');
            }
        });
    }

    /**
     * Restart Pollers
     */
    function restartPollers() {
        var showRestartResult = startStepRow('restartPollers');

        jQuery.ajax({
            url: './include/configuration/configGenerate/xml/restartPollers.php',
            type: 'POST',
            dataType: "xml",
            data: {
                poller: selectedPoller,
                mode: restartMode
            },
            success: function (data) {
                data = $(data);
                displayPhpErrorMsg('restart', data);
                if (isError(data) == "1") {
                    showRestartResult(true, data.find('error').text());
                    abortReason = data.find('error').text();
                    abortProgress();
                    return null;
                }
                showRestartResult(false, '');
                updateProgress();
                nextStep();
            },
            error: function (jqXHR) {
                showRestartResult(true, jqXHR.status === 403
                    ? 'You are not allowed to restart the monitoring engine' : msgTab['requestFailed']);
                displayDenied(jqXHR, 'restart', 'You are not allowed to restart the monitoring engine');
            }
        });
    }

    /**
     * Execute commands
     */
    function executeCommand() {
        var showCommandResult = startStepRow('executeCommand');
        jQuery.ajax({
            url: './include/configuration/configGenerate/xml/postcommand.php',
            type: 'POST',
            dataType: "xml",
            data: {
                poller: selectedPoller,
                centreon_token: jQuery("#Form").find('input[name="centreon_token"]').val(),
            },
            success: function (data) {
                data = $(data);
                var failed = isError(data) == "1";
                showCommandResult(failed, data.find('error').text(), postCommandHtml(data));
                if (failed) {
                    abortReason = data.find('error').text() || msgTab['commandsFailed']
                        .replace('%d', data.find('command[status="nok"]').length)
                        .replace('%d', data.find('command').length);
                    abortProgress();
                    return null;
                }
                updateProgress();
                nextStep();
            },
            error: function (jqXHR) {
                showCommandResult(true, jqXHR.status === 403
                    ? 'You are not allowed to execute the post generation command' : msgTab['requestFailed']);
                displayDenied(jqXHR, 'postcmd', 'You are not allowed to execute the post generation command');
            }
        });
    }

    /**
     * One block per command run: the poller, the command, its status and what it printed.
     */
    function postCommandHtml(responseXML) {
        var html = '';
        responseXML.find('command').each(function () {
            var command = jQuery(this);
            var output = command.find('output').text();
            html += '<div class="exportSummary">' + escapeHtml(command.attr('poller')) + ': '
                + escapeHtml(command.attr('name')) + ' <b>' + stepStatusHtml(command.attr('status')) + '</b></div>'
                + (output !== '' ? '<div class="exportEngineOutput exportCommandOutput">' + escapeHtml(output) + '</div>' : '');
        });
        return html !== '' ? html : '<div class="exportSummary">' + escapeHtml(msgTab['noPostCommand']) + '</div>';
    }

    /**
     * Returns 1 if is error
     * Returns 0 otherwise
     */
    function isError(responseXML) {
        var statuscode = responseXML.find("statuscode");
        if (statuscode.length) {
            return statuscode.text();
        }
        return 0;
    }

    /**
     * Action (generate, move, restart)
     */
    var errorClass = 'list_two';

    function displayPhpErrorMsg(action, responseXML) {
        var errors = responseXML.find('errorPhp');
        var titleError;
        if (errorClass == 'list_one') {
            errorClass = 'list_two';
        } else {
            errorClass = 'list_one';
        }
        if (errors.length == 0) {
            return;
        }
        switch (action) {
            case 'generate':
                titleError = '<b>Errors/warnings in generate</b>';
                break;
            case 'move':
                titleError = '<b>Errors/warnings in move files</b>';
                break;
            case 'restart':
                titleError = '<b>Errors/warnings in restart</b>';
                break;
        }

        var bodyErrors = document.getElementById('error_log');
        var trEl = document.createElement('tr');
        trEl.setAttribute('class', errorClass);
        bodyErrors.appendChild(trEl);
        var tdEl1 = document.createElement('td');
        tdEl1.setAttribute('class', 'FormRowField');
        tdEl1.innerHTML = titleError;
        trEl.appendChild(tdEl1);
        var tdEl2 = document.createElement('td');
        tdEl2.setAttribute('class', 'FormRowValue');
        tdEl2.innerHTML = '<span style="position: relative; float: left; margin-right: 5px;">' +
        '<a href="javascript:toggleErrorPhp(\'' + action + '\');" id="expend_' + action + '">[ + ]</a></span>';
        trEl.appendChild(tdEl2);
        var divErrors = document.createElement('div');
        divErrors.setAttribute('id', 'errors_' + action);
        divErrors.setAttribute('style', 'position: relative; float: left;');
        divErrors.style.visibility = 'hidden';
        tdEl2.appendChild(divErrors);
        for (var i = 0; i < errors.length; i++) {
            divErrors.innerHTML += errors.get(i).firstChild.data + "<br/>";
        }
    }

    function toggleErrorPhp(action) {
        var linkEl = document.getElementById('expend_' + action);
        var divErrors = document.getElementById('errors_' + action);
        if (linkEl.innerHTML == '[ + ]') {
            linkEl.innerHTML = '[ - ]';
            divErrors.style.visibility = 'visible';
        } else {
            linkEl.innerHTML = '[ + ]';
            divErrors.style.visibility = 'hidden';
        }
    }

    function cleanErrorPhp() {
        var bodyErrors = document.getElementById('error_log');
        while (bodyErrors.hasChildNodes()) {
            bodyErrors.removeChild(bodyErrors.firstChild);
        }
    }

    /**
     * Updates progress
     */
    function updateProgress() {
        var pct = 0;
        if (typeof(curProgress) != 'undefined' && typeof(stepProgress) != 'undefined') {
            pct = curProgress + stepProgress;
            curProgress += stepProgress;
        }
        if (pct > 100) {
            pct = 100;
        }
        $('#progress_bar').progressbar('value', pct);
        $('#progressPct').html(Math.round(pct) + "%");
    }

    /**
     * Toggle debug
     */
    function toggleDebug(pollerId) {
        if (pollerId) {
            if ($('#debug_' + pollerId).is(':visible')) {
                $('#togglerp_' + pollerId).show();
                $('#togglerm_' + pollerId).hide();
                $('#debug_' + pollerId).hide();
            } else {
                $('#togglerp_' + pollerId).hide();
                $('#togglerm_' + pollerId).show();
                $('#debug_' + pollerId).show();
            }
        }
    }

    function displayDenied(jqXHR, action, defaultMessage) {
        if (jqXHR.responseXML) {
            var data = $(jqXHR.responseXML);
            abortReason = data.find('error').text();
            displayPhpErrorMsg(action, data);
        } else {
            abortReason = jqXHR.status === 403 ? defaultMessage : msgTab['requestFailed'];
        }
        abortProgress();
    }

    function abortProgress() {
        // The rows still waiting will not run.
        exportPollers.forEach(function (poller) {
            if (poller.state === 'waiting') {
                poller.state = 'skipped';
            }
        });
        // Show the first row in error.
        var failedRow = exportPollers.filter(function (poller) {
            return poller.state === 'nok';
        })[0];
        if (failedRow) {
            followRow(failedRow);
        }
        renderPollerExport();
        showSummary("<font color='red'>NOK</font>", msgTab['abort'] + (abortReason ? ' ' + abortReason : ''));
        $('#progress_bar').addClass('exportFailed');
        exportBtn.disabled = false;
        steps = new Array();
    }
</script>
