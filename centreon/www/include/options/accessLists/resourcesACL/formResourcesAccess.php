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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\Exception\ConnectionException;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Core\Common\Domain\Exception\CollectionException;
use Core\Common\Domain\Exception\RepositoryException;
use Core\Common\Domain\Exception\ValueObjectException;
use Core\Common\Infrastructure\ExceptionLogger\ExceptionLogger;

if (! isset($centreon)) {
    exit();
}

/**
 * Resolve display names for a bounded list of already-linked ids.
 *
 * Used only to pre-populate the select2 widgets below with the handful of
 * items already attached to *this* ACL resource (never the full catalog),
 * so the lookup stays cheap regardless of platform size. Callers are
 * expected to catch the same exceptions as the other queries in this file.
 *
 * @throws ValueObjectException
 * @throws CollectionException
 * @throws ConnectionException
 *
 * @return array<string,int> name => id, ready to use as select2 'defaultDataset'
 */
function fetchNamesByIds($pearDB, string $table, string $idColumn, string $nameColumn, array $ids): array
{
    $names = [];
    if ($ids === []) {
        return $names;
    }

    $placeholders = [];
    $parameters = [];
    foreach (array_values($ids) as $index => $id) {
        $placeholders[] = ':id' . $index;
        $parameters[] = QueryParameter::int('id' . $index, (int) $id);
    }

    $rows = $pearDB->fetchAllAssociative(
        'SELECT ' . $idColumn . ', ' . $nameColumn . ' FROM ' . $table
        . ' WHERE ' . $idColumn . ' IN (' . implode(',', $placeholders) . ')',
        new QueryParameters($parameters)
    );

    foreach ($rows as $row) {
        $names[$row[$nameColumn]] = $row[$idColumn];
    }

    return $names;
}

// Database retrieve information for LCA
$allHostsChecked = false;
$allHostgroupsChecked = false;
$allServicegroupsChecked = false;
$defaultGroups = [];
$defaultPollers = [];
$defaultHosts = [];
$defaultHostExcludes = [];
$defaultHostgroups = [];
$defaultServiceCategories = [];
$defaultHostCategories = [];
$defaultServiceGroups = [];
$defaultMetaServices = [];

if ($o === RESOURCE_ACCESS_MODIFY || $o === RESOURCE_ACCESS_WATCH) {

    try {
        $queryParameters = new QueryParameters([
            QueryParameter::int('resourceAccessId', $aclId),
        ]);

        $aclResourceInformation = $pearDB->fetchAssociative(
            'SELECT * FROM acl_resources WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        $acl = array_map('myDecode', $aclResourceInformation);

        $allHostsChecked = ($acl['all_hosts'] ?? '0') === '1';
        $allHostgroupsChecked = ($acl['all_hostgroups'] ?? '0') === '1';
        $allServicegroupsChecked = ($acl['all_servicegroups'] ?? '0') === '1';

        // poller relations
        $acl['acl_pollers'] = $pearDB->fetchFirstColumn(
            'SELECT poller_id FROM acl_resources_poller_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // host relations
        $acl['acl_hosts'] = $pearDB->fetchFirstColumn(
            'SELECT host_host_id FROM acl_resources_host_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // host exclusions
        $acl['acl_hostexclude'] = $pearDB->fetchFirstColumn(
            'SELECT host_host_id FROM acl_resources_hostex_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // host groups relations
        $acl['acl_hostgroup'] = $pearDB->fetchFirstColumn(
            'SELECT hg_hg_id FROM acl_resources_hg_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // ACL Groups relations
        $acl['acl_groups'] = $pearDB->fetchFirstColumn(
            'SELECT DISTINCT acl_group_id FROM acl_res_group_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // Service categories relations
        $acl['acl_sc'] = $pearDB->fetchFirstColumn(
            'SELECT DISTINCT sc_id FROM acl_resources_sc_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // Host categories relations
        $acl['acl_hc'] = $pearDB->fetchFirstColumn(
            'SELECT DISTINCT hc_id FROM acl_resources_hc_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // Service groups relations
        $acl['acl_sg'] = $pearDB->fetchFirstColumn(
            'SELECT DISTINCT sg_id FROM acl_resources_sg_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // Meta services relations
        $acl['acl_meta'] = $pearDB->fetchFirstColumn(
            'SELECT DISTINCT meta_id FROM acl_resources_meta_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // Image folder relations
        $acl['acl_image_folder'] = $pearDB->fetchFirstColumn(
            'SELECT DISTINCT dir_id FROM acl_resources_image_folder_relations WHERE acl_res_id = :resourceAccessId',
            $queryParameters
        );

        // Resolve display names only for the (small) set of ids already linked to
        // this rule. No full-catalog query happens here: the browsable option
        // lists for these fields are served on demand by the select2 'ajax'
        // widgets below instead.
        //
        // When the corresponding "include all ..." flag is already on,
        // individual selections are moot (and may be large/stale leftovers from
        // before the flag was switched on) - don't resolve or embed them at all.
        $defaultGroups = fetchNamesByIds($pearDB, 'acl_groups', 'acl_group_id', 'acl_group_name', $acl['acl_groups']);
        $defaultPollers = fetchNamesByIds($pearDB, 'nagios_server', 'id', 'name', $acl['acl_pollers']);
        $defaultHosts = $allHostsChecked
            ? []
            : fetchNamesByIds($pearDB, 'host', 'host_id', 'host_name', $acl['acl_hosts']);
        $defaultHostExcludes = $allHostgroupsChecked
            ? []
            : fetchNamesByIds($pearDB, 'host', 'host_id', 'host_name', $acl['acl_hostexclude']);
        $defaultHostgroups = $allHostgroupsChecked
            ? []
            : fetchNamesByIds($pearDB, 'hostgroup', 'hg_id', 'hg_name', $acl['acl_hostgroup']);
        $defaultServiceCategories = fetchNamesByIds($pearDB, 'service_categories', 'sc_id', 'sc_name', $acl['acl_sc']);
        $defaultHostCategories = fetchNamesByIds($pearDB, 'hostcategories', 'hc_id', 'hc_name', $acl['acl_hc']);
        $defaultServiceGroups = $allServicegroupsChecked
            ? []
            : fetchNamesByIds($pearDB, 'servicegroup', 'sg_id', 'sg_name', $acl['acl_sg']);
        $defaultMetaServices = fetchNamesByIds($pearDB, 'meta_service', 'meta_id', 'meta_name', $acl['acl_meta']);
    } catch (ValueObjectException|CollectionException|ConnectionException $e) {
        $exception = new RepositoryException(
            message: 'Error while retrieving ACL information',
            context: ['aclId' => $aclId],
            previous: $e
        );
        ExceptionLogger::create()->log($exception);

        throw $exception;
    }
}

// GET data that will fill the Image Folders selector - the only remaining
// advmultiselect-backed field. All other large-scale selectors (groups,
// pollers, hosts, hostgroups, servicegroups, categories, meta services) are
// now ajax-backed select2 widgets, so their full catalogs are no longer
// preloaded here: previously this block unconditionally loaded every row of
// every one of those tables into PHP arrays on *every* page view, which is
// what produced a multi-hundred-thousand-option dual-listbox payload on large
// platforms. Image folders (`view_img_dir`) stays as-is: it's a small,
// bounded, admin-curated media directory list, not part of that problem, and
// there is no existing ajax REST endpoint for it.
try {
    $imageFolders = $pearDB->fetchAllKeyValue("SELECT dir_id, dir_name FROM view_img_dir WHERE dir_name NOT IN ('dashboards', 'ppm', 'centreon-map') ORDER BY dir_name");
} catch (ConnectionException $e) {
    $exception = new RepositoryException(
        message: 'Error while retrieving data to fill the selectors for ACL form',
        previous: $e
    );
    ExceptionLogger::create()->log($exception);

    throw $exception;
}

// Var information to format the element
$attrsText = [
    'size' => '30',
];
$attrsText2 = [
    'size' => '60',
];
$attrsAdvSelect = [
    'style' => 'width: 300px; height: 220px;',
];
$attrsTextarea = [
    'rows' => '3',
    'cols' => '80',
];
$eTemplate = '<table><tr><td><div class="ams">{label_2}</div>{unselected}</td><td align="center">{add}<br />'
. '<br /><br />{remove}</td><td><div class="ams">{label_3}</div>{selected}</td></tr></table>';

const RESOURCES_ACCESS_BASE_ROUTE = './api/internal.php';

// Form begin
$form = new HTML_QuickFormCustom('Form', 'POST', '?p=' . $p);
if ($o == RESOURCE_ACCESS_ADD) {
    $form->addElement('header', 'title', _('Add an ACL'));
} elseif ($o == RESOURCE_ACCESS_MODIFY) {
    $form->addElement('header', 'title', _('Modify an ACL'));
} elseif ($o == RESOURCE_ACCESS_WATCH) {
    $form->addElement('header', 'title', _('View an ACL'));
}

// LCA basic information
$form->addElement('header', 'information', _('General Information'));
$form->addElement('header', 'hostgroups', _('Host Groups Shared'));
$form->addElement('header', 'services', _('Filters'));
$form->addElement('text', 'acl_res_name', _('Access list name'), $attrsText);
$form->addElement('text', 'acl_res_alias', _('Description'), $attrsText2);

$tab = [];
$tab[] = $form->createElement('radio', 'acl_res_activate', null, _('Enabled'), '1');
$tab[] = $form->createElement('radio', 'acl_res_activate', null, _('Disabled'), '0');
$form->addGroup($tab, 'acl_res_activate', _('Status'), '&nbsp;');
$form->setDefaults(['acl_res_activate' => '1']);

// All hosts checkbox definition
$allHosts[] = $form->createElement(
    'checkbox',
    'all_hosts',
    '&nbsp;',
    '',
    ['id' => 'all_hosts', 'onClick' => 'toggleTableDeps(this)']
);
$form->addGroup($allHosts, 'all_hosts', _('Include all hosts'), '&nbsp;&nbsp;');

// All host groups checkbox definition
$allHostgroups[] = $form->createElement(
    'checkbox',
    'all_hostgroups',
    '&nbsp;',
    '',
    ['id' => 'all_hostgroups', 'onClick' => 'toggleTableDeps(this)']
);
$form->addGroup($allHostgroups, 'all_hostgroups', _('Include all hostgroups'), '&nbsp;&nbsp;');

// All service groups checkbox definition
$allServiceGroups[] = $form->createElement(
    'checkbox',
    'all_servicegroups',
    '&nbsp;',
    '',
    ['id' => 'all_servicegroups', 'onClick' => 'toggleTableDeps(this)']
);
$form->addGroup($allServiceGroups, 'all_servicegroups', _('Include all servicegroups'), '&nbsp;&nbsp;');

// All directories (medias) checkbox definition
$allImageFolders[] = $form->createElement(
    'checkbox',
    'all_image_folders',
    '&nbsp;',
    '',
    ['id' => 'all_image_folders', 'onClick' => 'toggleTableDeps(this)', 'checked' => true]
);
$form->addGroup($allImageFolders, 'all_image_folders', _('Include all image folders'), '&nbsp;&nbsp;');

// Contact implied
$form->addElement('header', 'contacts_infos', _('People linked to this Access list'));

$form->addElement(
    'select2',
    'acl_groups',
    _('Linked Groups'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE
            . '?object=centreon_administration_aclgroup&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultGroups,
    ]
);

$form->addElement('header', 'Host_infos', _('Shared Resources'));
$form->addElement('header', 'Image_Folder_info', _('Shared image folders'));
$form->addElement('header', 'help', _('Help'));
$form->addElement(
    'header',
    'HSharedExplain',
    _('<b><i>Help :</i></b> Select hosts and hostgroups that can be seen by associated users. '
        . 'You also have the possibility to exclude host(s) from selected hostgroup(s).')
);
$form->addElement(
    'header',
    'SSharedExplain',
    _('<b><i>Help :</i></b> Select services that can be seen by associated users.')
);
$form->addElement(
    'header',
    'MSSharedExplain',
    _('<b><i>Help :</i></b> Select meta services that can be seen by associated users.')
);

$form->addElement(
    'header',
    'ImageFoldersSharedExplain',
    _('<b><i>Help :</i></b> Select image folders that can be seen by associated users.')
);
$form->addElement(
    'header',
    'FilterExplain',
    _('<b><i>Help :</i></b> Select the filter(s) you want to apply to the '
        . 'resource definition for a more restrictive view.')
);

// Pollers
$form->addElement(
    'select2',
    'acl_pollers',
    _('Poller Filter'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE . '?object=centreon_configuration_poller&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultPollers,
    ]
);

// Hosts
$form->addElement(
    'select2',
    'acl_hosts',
    _('Hosts'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE . '?object=centreon_configuration_host&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultHosts,
    ]
);

// Host Groups
$form->addElement(
    'select2',
    'acl_hostgroup',
    _('Host Groups'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE
            . '?object=centreon_configuration_hostgroup&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultHostgroups,
    ]
);

$form->addElement(
    'select2',
    'acl_hostexclude',
    _('Exclude hosts from selected host groups'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE . '?object=centreon_configuration_host&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultHostExcludes,
    ]
);

// Service Filters
$form->addElement(
    'select2',
    'acl_sc',
    _('Service Category Filter'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE
            . '?object=centreon_configuration_servicecategory&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultServiceCategories,
    ]
);

// Host Filters
$form->addElement(
    'select2',
    'acl_hc',
    _('Host Category Filter'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE
            . '?object=centreon_configuration_hostcategory&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultHostCategories,
    ]
);

// Service Groups Add
$form->addElement(
    'select2',
    'acl_sg',
    _('Service Groups'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE
            . '?object=centreon_configuration_servicegroup&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultServiceGroups,
    ]
);

// Meta Services
$form->addElement(
    'select2',
    'acl_meta',
    _('Meta Services'),
    [],
    [
        'datasourceOrigin' => 'ajax',
        'availableDatasetRoute' => RESOURCES_ACCESS_BASE_ROUTE . '?object=centreon_configuration_meta&action=list',
        'multiple' => true,
        'defaultDataset' => $defaultMetaServices,
    ]
);

// Images
$attrsAdvSelect['id'] = 'imageFolderAdvancedSelect';
$ams2 = $form->addElement(
    'advmultiselect',
    'acl_image_folder',
    [_('Image folders'), _('Available'), _('Selected')],
    $imageFolders,
    $attrsAdvSelect,
    SORT_ASC
);

$ams2->setButtonAttributes('add', ['value' => _('Add'), 'class' => 'btc bt_success']);
$ams2->setButtonAttributes('remove', ['value' => _('Remove'), 'class' => 'btc bt_danger']);
$ams2->setElementTemplate($eTemplate);
echo $ams2->getElementJs(false);

// Further informations
$form->addElement('header', 'furtherInfos', _('Additional Information'));
$form->addElement('textarea', 'acl_res_comment', _('Comments'), $attrsTextarea);

$form->addElement('hidden', 'acl_res_id');

$redirect = $form->addElement('hidden', 'o');
$redirect->setValue($o);

// Form Rules
$form->applyFilter('__ALL__', 'myTrim');
$form->addRule('acl_res_name', _('Required'), 'required');
$form->registerRule('exist', 'callback', 'testExistence');

if (
    $o === RESOURCE_ACCESS_ADD
    || $o === RESOURCE_ACCESS_MODIFY
) {
    $form->addRule('acl_res_name', _('Already exists'), 'exist');
}
$form->setRequiredNote(_('Required field'));

// Smarty template initialization
$tpl = SmartyBC::createSmartyTemplate(__DIR__);

$formDefaults = $acl ?? [];
$formDefaults['all_hosts[all_hosts]'] = $formDefaults['all_hosts'] ?? '0';
$formDefaults['all_hostgroups[all_hostgroups]'] = $formDefaults['all_hostgroups'] ?? '0';
$formDefaults['all_servicegroups[all_servicegroups]'] = $formDefaults['all_servicegroups'] ?? '0';

// By default we want this to be checked
$formDefaults['all_image_folders[all_image_folders]'] = $formDefaults['all_image_folders'] ?? '1';

if ($o === RESOURCE_ACCESS_WATCH) {
    $form->addElement('button', 'change', _('Modify'), ['onClick' => "javascript:window.location.href='?p=" . $p . '&o=c&acl_id=' . $aclId . "'", 'class' => 'btc bt_success']);
    $form->setDefaults($formDefaults);
    $form->freeze();
} elseif ($o === RESOURCE_ACCESS_MODIFY) {
    $subC = $form->addElement('submit', 'submitC', _('Save'), ['class' => 'btc bt_success']);
    $res = $form->addElement('reset', 'reset', _('Delete'), ['class' => 'btc bt_danger']);
    $form->setDefaults($formDefaults);
} elseif ($o === RESOURCE_ACCESS_ADD) {
    $subA = $form->addElement('submit', 'submitA', _('Save'), ['class' => 'btc bt_success']);
    $res = $form->addElement('reset', 'reset', _('Delete'), ['class' => 'btc bt_danger']);
}
$tpl->assign('msg', ['changeL' => 'main.php?p=' . $p . '&o=c&lca_id=' . $aclId, 'changeT' => _('Modify')]);

// prepare help texts
$helptext = '';
include_once 'help.php';
foreach ($help as $key => $text) {
    $helptext .= '<span style="display:none" id="help:' . $key . '">' . $text . '</span>' . "\n";
}
$tpl->assign('helptext', $helptext);

$valid = false;
if ($form->validate()) {
    $aclObj = $form->getElement('acl_res_id');
    if ($form->getSubmitValue('submitA')) {
        try {
            $aclObj->setValue(insertLCAInDB());
        } catch (RepositoryException $e) {
            CentreonLog::create()->error(
                logTypeId: CentreonLog::TYPE_BUSINESS_LOG,
                message: 'Error while inserting ACL: ' . $e->getMessage(),
                exception: $e,
            );

            throw $e;
        }
    } elseif ($form->getSubmitValue('submitC')) {
        try {
            updateLCAInDB($aclObj->getValue());
        } catch (RepositoryException $e) {
            CentreonLog::create()->error(
                logTypeId: CentreonLog::TYPE_BUSINESS_LOG,
                message: 'Error while updating ACL: ' . $e->getMessage(),
                customContext: ['aclId' => $aclObj->getValue()],
                exception: $e,
            );

            throw $e;
        }
    }
    require_once 'listsResourcesAccess.php';
} else {
    $action = $form->getSubmitValue('action');
    if ($valid && $action['action']) {
        require_once 'listsResourcesAccess.php';
    } else {
        // Apply a template definition
        $renderer = new HTML_QuickForm_Renderer_ArraySmarty($tpl, true);
        $renderer->setRequiredTemplate('{$label}&nbsp;<font color="red" size="1">*</font>');
        $renderer->setErrorTemplate('<font color="red">{$error}</font><br />{$html}');
        $form->accept($renderer);
        $tpl->assign('form', $renderer->toArray());
        $tpl->assign('o', $o);
        $tpl->assign('sort1', _('General Information'));
        $tpl->assign('sort2', _('Host Resources'));
        $tpl->assign('sort3', _('Service Resources'));
        $tpl->assign('sort4', _('Meta Services'));
        $tpl->assign('sort5', _('Filters'));
        $tpl->assign('sort6', _('Image folders'));
        $tpl->display('formResourcesAccess.ihtml');
    }
}
?>
<script type='text/javascript'>
    function toggleTableDeps(element) {
        // Targets a stable wrapper span instead of a literal <table>: the old
        // advmultiselect widget always rendered its own <table>, which is what
        // this used to look for; select2 doesn't render one, so the lookup is
        // pinned to an explicit '.acl-toggle-target' wrapper added around the
        // governed fields in formResourcesAccess.ihtml instead. This also
        // covers the Image folders field, which still uses advmultiselect
        // today but would silently stop hiding on check if that ever changes,
        // same as it did for hosts/host groups/service groups here.
        jQuery(element).parents('td.FormRowValue:first').children('.acl-toggle-target').toggle(
            !jQuery(element).is(':checked')
        );
    }

    jQuery(() => {
        toggleTableDeps(jQuery('#all_hosts'));
        toggleTableDeps(jQuery('#all_hostgroups'));
        toggleTableDeps(jQuery('#all_servicegroups'));
        toggleTableDeps(jQuery('#all_image_folders'));
    });
</script>
