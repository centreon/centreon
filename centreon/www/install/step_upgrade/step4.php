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

session_start();
define('STEP_NUMBER', 4);

$_SESSION['step'] = STEP_NUMBER;
require_once '../steps/functions.php';
require_once __DIR__ . '/../../../config/centreon.config.php';
$template = getTemplate('templates');

/*
** Get and check initial Centreon version.
** Should be >= 2.8.0-beta1.
*/
$current = $_SESSION['CURRENT_VERSION'];
$supported = version_compare($current, '2.8.0-beta1') >= 0;
if (! $supported) {
    $troubleshootTxt1 = _('Upgrade to this release requires Centreon >= 2.8.0-beta1.');
    $troubleshootTxt2 = sprintf(_('Your current version is %s.'), $current);
    $troubleshootTxt3 = _('Please upgrade to an intermediate release (ie. 2.8.x) first.');
    $contents .= sprintf(
        '<p class="required">%s<br/>%s<br/>%s</p>',
        $troubleshootTxt1,
        $troubleshootTxt2,
        $troubleshootTxt3
    );

    // Print upcoming database upgrade steps.
} else {
    $contents = _('<p>Currently upgrading... please do not interrupt this process.</p>');
    $contents .= "<table cellpadding='0' cellspacing='0' border='0' width='80%' class='StyleDottedHr' align='center'>
                    <thead>
                        <tr>
                            <th>" . _('Step') . '</th>
                            <th>' . _('Status') . "</th>
                        </tr>
                    </thead>
                    <tbody id='step_contents'>
                    </tbody>
                  </table>";

    $troubleshootTxt1 = _('You seem to be having trouble with your upgrade.');
    $troubleshootTxt1bis = sprintf(
        _('Please check the "prod.upgrade.log" and the "prod.web.log" located in "%s" for more details'),
        _CENTREON_LOG_
    );
    $troubleshootTxt2 = _('You may refer to the line in the specified file in order to correct the issue.');
    $troubleshootTxt3 = sprintf(_('The SQL files are located in "%s"'), _CENTREON_PATH_ . 'www/install/sql/');
    $troubleshootTxt4 = _('But do not edit the SQL files unless you know what you are doing.'
        . 'Refresh this page when the problem is fixed.');
    $contents .= sprintf(
        '<br/><p id="troubleshoot" style="display:none;">%s<br/><br/>%s<br/>%s<br/><br/>%s<br/>%s</p>',
        $troubleshootTxt1,
        $troubleshootTxt1bis,
        $troubleshootTxt2,
        $troubleshootTxt3,
        $troubleshootTxt4
    );

    /*
    ** To find the next version that we should update to, we will look in
    ** the www/install/php directory where all PHP update scripts are
    ** stored. We will extract the target version from the filename and find
    ** the closest version to the current version.
    */
    $next = '';
    if ($handle = opendir('../php')) {
        while (false !== ($file = readdir($handle))) {
            if (preg_match('/Update-([a-zA-Z0-9\-\.]+)\.php/', $file, $matches)) {
                if ((version_compare($current, $matches[1]) < 0)
                    && (empty($next) || (version_compare($matches[1], $next) < 0))) {
                    $next = $matches[1];
                }
            }
        }
        closedir($handle);
    }
}

// Generate template.
$title = _('Installation');
$template->assign('step', STEP_NUMBER);
$template->assign('title', $title);
$template->assign('content', $contents);
$template->assign('blockPreview', 1);
$template->display('content.tpl');
?>
<script type='text/javascript'>
    var step = <?php echo STEP_NUMBER; ?>;
    var myCurrent;
    var myNext;
    var result = false;
    var stepContent = jQuery('#step_contents');

    jQuery(function () {
        myCurrent = '<?php echo $current; ?>';
        myNext = '<?php echo $next; ?>';
        jQuery("input[type=button]").hide();
        if (! <?php echo json_encode($supported); ?>) {
            return;
        }
        if (myCurrent !== '' && myNext !== '') {
            nextStep(myCurrent, myNext);
        } else {
            finishUpgrade();
        }
    });

    /**
     * Go to next upgrade script
     *
     * @param string current
     * @param string next
     * @return void
     */
    function nextStep(current, next) {
        stepContent.append('<tr>');
        stepContent.append('<td>' + current + ' to ' + next + '</td>');
        stepContent.append('<td style="font-weight: bold;" name="'
            + replaceDot(current) + '"><img src="../img/misc/ajax-loader.gif"></td>');
        stepContent.append('</tr>');
        doProcess(
            true,
            './step_upgrade/process/process_step' + step + '.php'
            , {'current': current, 'next': next},
            function (response) {
                let data = jQuery.parseJSON(response);
                jQuery('td[name=' + replaceDot(current) + ']').html(data['msg']);
                if (data['result'] === "0") {
                    jQuery('#troubleshoot').hide();
                    if (data['next']) {
                        nextStep(data['current'], data['next']);
                    } else {
                        finishUpgrade();
                    }
                } else {
                    jQuery('#troubleshoot').show();
                    jQuery('#refresh').show();
                }
            });
    }

    // Holds Next back until the engine context creation passes.
    var engineContextFailed = false;

    /**
     * Run the steps following the legacy scripts, also on a refresh once they all passed
     *
     * @return void
     */
    function finishUpgrade() {
        migrateDatabases(function () {
            generateEngineContextConfiguration(updateModules);
        });
    }

    /**
     * @param function onSuccess
     */
    function migrateDatabases(onSuccess) {
        stepContent.append('<tr>');
        stepContent.append('<td>Database migrations</td>');
        stepContent.append('<td style="font-weight: bold;" name="migrations"><img src="../img/misc/ajax-loader.gif"></td>');
        stepContent.append('</tr>');
        doProcess(
            true,
            './step_upgrade/process/process_migrations.php',
            null,
            function (response) {
                const data = parseResponse(response, {'result': 1, 'msg': "<span style='color:red;'>Unexpected response</span>"});
                jQuery('td[name="migrations"]').html(data['msg']);
                if (data['result'] === 0) {
                    jQuery('#troubleshoot').hide();
                    onSuccess();
                } else {
                    jQuery('#troubleshoot').show();
                    jQuery('#refresh').show();
                }
            },
            function (jqXHR) {
                const message = [0, 502, 504].includes(jqXHR.status)
                    ? 'No answer, the migrations may still be running: wait, then Refresh'
                    : 'Request failed';
                jQuery('td[name="migrations"]').html("<span style='color:red;'>" + message + '</span>');
                jQuery('#troubleshoot').show();
                jQuery('#refresh').show();
            }
        );
    }

    function generateEngineContextConfiguration(onSuccess) {
      stepContent.append('<tr>');
      stepContent.append('<td>Engine Context Configuration Creation</td>');
      stepContent.append(
        '<td style="font-weight: bold;" name="engine.context"><img src="../img/misc/ajax-loader.gif"></td>'
      );
      stepContent.append('</tr>');
      doProcess(
        true,
        './steps/process/createEngineContextConfiguration.php',
        null,
        function (response) {
          const data = parseResponse(response, {'result': 1, 'msg': 'Unexpected response'});
          if (data['result'] === 0) {
            jQuery('td[name="engine.context"]').html("<span style='color:#88b917;'>" + data['msg'] + '</span>');
            jQuery('#troubleshoot').hide();
            onSuccess();
          } else {
            jQuery('td[name="engine.context"]').html("<span style='color:red;'>" + data['msg'] + '</span>');
            engineContextFailed = true;
            // Not blocking: the modules and the cache do not depend on it.
            onSuccess();
          }
        },
        function () {
          jQuery('td[name="engine.context"]').html("<span style='color:red;'>Request failed</span>");
          engineContextFailed = true;
          onSuccess();
        }
      )
    }

    /**
     * Upgrade the outdated modules, then clear the application caches once
     *
     * @return void
     */
    function updateModules() {
      doProcess(
        true,
        './step_upgrade/process/process_modules.php',
        {'action': 'list'},
        function (response) {
          const data = parseModuleResponse(response);
          if (data['warning']) {
            reportModulesFailure(data['msg']);
          }
          updateNextModule(data['modules'] || [], 0);
        },
        function () {
          reportModulesFailure('Failed, retry it from the Extension Manager');
          clearCache();
        }
      );
    }

    /**
     * @param string message
     * @return void
     */
    function reportModulesFailure(message) {
      stepContent.append('<tr>');
      stepContent.append('<td>Modules upgrade</td>');
      stepContent.append("<td style='font-weight: bold; color: orange;'>" + message + '</td>');
      stepContent.append('</tr>');
    }

    /**
     * Upgrade the next module: a failure is a warning, a still-running update stops the wizard
     *
     * @param array modules
     * @param int index
     * @return void
     */
    function updateNextModule(modules, index) {
      if (index >= modules.length) {
        clearCache();
        return;
      }

      const cell = '<td style="font-weight: bold;" name="module-' + index + '"><img src="../img/misc/ajax-loader.gif"></td>';
      const report = function (data) {
        const color = data['warning'] || data['result'] !== 0 ? 'orange' : '#88b917';
        jQuery('td[name="module-' + index + '"]').html("<span style='color:" + color + ";'>" + data['msg'] + '</span>');
        updateNextModule(modules, index + 1);
      };
      // The next update and the cache clear would overlap the running one.
      const stop = function (message) {
        jQuery('td[name="module-' + index + '"]').html("<span style='color:red;'>" + message + '</span>');
        jQuery('#troubleshoot').show();
        jQuery('#refresh').show();
      };
      stepContent.append('<tr>');
      stepContent.append(jQuery('<td>').text('Module ' + modules[index] + ' upgrade'));
      stepContent.append(cell);
      stepContent.append('</tr>');
      doProcess(
        true,
        './step_upgrade/process/process_modules.php',
        {'action': 'update', 'id': modules[index]},
        function (response) {
          const data = parseModuleResponse(response);
          if (data['busy']) {
            stop(data['msg']);
            return;
          }
          report(data);
        },
        function (jqXHR) {
          // No answer: the upgrade may still run behind it.
          if ([0, 502, 504].includes(jqXHR.status)) {
            stop('No answer, the upgrade may still be running or waiting for another update: wait, then Refresh');
            return;
          }
          report({'warning': true, 'msg': 'Failed, retry it from the Extension Manager'});
        }
      );
    }

    /**
     * Parse a step response, which a PHP warning or an HTML error page may replace
     *
     * @param string response
     * @param object fallback the data to use when the response is not JSON
     * @return object
     */
    function parseResponse(response, fallback) {
      try {
        return jQuery.parseJSON(response);
      } catch (e) {
        console.error(response);
        return fallback;
      }
    }

    /**
     * Parse a module step response
     *
     * @param string response
     * @return object
     */
    function parseModuleResponse(response) {
      return parseResponse(response, {'warning': true, 'msg': 'Failed, retry it from the Extension Manager', 'modules': []});
    }

    /**
     * Clear the application caches
     *
     * @return void
     */
    function clearCache() {
      stepContent.append('<tr>');
      stepContent.append('<td>Application cache generation</td>');
      stepContent.append(
        '<td style="font-weight: bold;" name="api.cache"><img src="../img/misc/ajax-loader.gif"></td>'
      );
      stepContent.append('</tr>');
      doProcess(
        true,
        './step_upgrade/process/process_modules.php',
        {'action': 'clearCache'},
        function (response) {
          const data = parseResponse(response, {'result': 1, 'msg': 'Unexpected response'});
          if (data['result'] === 0) {
            jQuery('td[name="api.cache"]').html("<span style='color:#88b917;'>" + data['msg'] + '</span>');
            jQuery('#troubleshoot').toggle(engineContextFailed);
            jQuery('#next').toggle(!engineContextFailed);
            jQuery('#refresh').toggle(engineContextFailed);
            result = !engineContextFailed;
          } else {
            jQuery('td[name="api.cache"]').html("<span style='color:red;'>" + data['msg'] + '</span>');
            jQuery('#refresh').show();
          }
        },
        function () {
          jQuery('td[name="api.cache"]').html("<span style='color:red;'>Request failed</span>");
          jQuery('#refresh').show();
        }
      );
    }

    /**
     * Replace dot with dash characters
     *
     * @param string str
     * @return void
     */
    function replaceDot(str) {
        return str.replace(/\./g, '-');
    }

    /**
     * Validates info
     *
     * @return bool
     */
    function validation() {
        return result;
    }
</script>
