		<!-- Général -->
		<div data-bind="visible: tab()==='general'" style="display:none">
			<h5><?= $t('common.general') ?></h5>
			<div class="card"><div class="card-body">
				<div class="row">
					<?php
					// Ligne de réglage : label [+ tooltip i18n "<clé>_help"] + zone
					// de contrôle - seuls l'input/select/case varient par ligne.
					// $sRow('settings.x', help?, 'for-id') ... contrôle ... $sRowEnd()
					$sRow = function (string $label, bool $help = false,
						string $for = '') use ($t): void { ?>
					<div class="col-12 col-xxl-6">
						<div class="row align-items-center mb-2">
							<label class="col-md-4 col-form-label col-form-label-sm"<?= $for === '' ? '' : ' for="' . htmlspecialchars($for) . '"' ?>><?= $t($label) ?><?php if ($help): ?> <i class="fa-regular fa-circle-question help-icon" tabindex="0"
								data-bind="tooltip: '<?= $label ?>_help'"></i><?php endif; ?></label>
							<div class="col-md-8"><?php };
					$sRowEnd = function (): void { ?></div></div></div><?php };
					?>
					<?php $sRow('settings.messages_per_page'); ?>
								<select class="form-select form-select-sm" data-bind="value: values().messages_per_page">
									<option value="25">25</option><option value="50">50</option>
									<option value="100">100</option><option value="200">200</option>
								</select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.layout'); ?>
								<select class="form-select form-select-sm" data-bind="value: values().layout">
									<option value="horizontal"><?= $t('settings.layout.horizontal') ?></option>
									<option value="vertical"><?= $t('settings.layout.vertical') ?></option>
								</select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.view_images', true); ?>
								<select class="form-select form-select-sm" data-bind="value: values().view_images">
									<option value="ask"><?= $t('settings.view_images.ask') ?></option>
									<option value="match"><?= $t('settings.view_images.match') ?></option>
									<option value="always"><?= $t('settings.view_images.always') ?></option>
								</select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.mdn_mode', true); ?>
								<select class="form-select form-select-sm" data-bind="value: values().mdn_mode">
									<option value="ask"><?= $t('settings.mdn_mode.ask') ?></option>
									<option value="never"><?= $t('settings.mdn_mode.never') ?></option>
								</select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.reply_button'); ?>
								<select class="form-select form-select-sm" data-bind="value: values().msg_default_action">
									<option value="reply"><?= $t('app.reply') ?></option>
									<option value="reply_all"><?= $t('app.reply_all') ?></option>
								</select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.after_delete'); ?>
								<select class="form-select form-select-sm" data-bind="value: values().after_delete">
									<option value="next"><?= $t('settings.after_delete.next') ?></option>
									<option value="prev"><?= $t('settings.after_delete.prev') ?></option>
									<option value="close"><?= $t('settings.after_delete.close') ?></option>
								</select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.keyboard_shortcuts', true, 'st-keys'); ?>
								<div class="form-check">
								<input class="form-check-input" type="checkbox" id="st-keys" data-bind="checked: values().keyboard_shortcuts">
							</div>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.mark_read_delay'); ?>
								<input type="number" min="0" max="300" class="form-control form-control-sm" data-bind="value: values().mark_read_delay">
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.contacts_autosave', true, 'st-autosave'); ?>
								<div class="form-check">
								<input class="form-check-input" type="checkbox" id="st-autosave" data-bind="checked: values().contacts_autosave">
							</div>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.compose_autosave', true); ?>
								<input type="number" min="0" max="300" class="form-control form-control-sm" data-bind="value: values().compose_autosave">
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.autologout'); ?>
								<input type="number" min="0" max="1440" class="form-control form-control-sm" data-bind="value: values().autologout">
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.list_refresh'); ?>
								<select class="form-select form-select-sm" data-bind="options: refreshOptions,
									optionsText: 'label', optionsValue: 'value', value: values().list_refresh"></select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.notify_new_mail', true, 'st-notify'); ?>
								<div class="form-check">
									<input class="form-check-input" type="checkbox" id="st-notify"
										data-bind="checked: values().notify_new_mail, event: { change: toggleNotify }">
								</div>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.theme'); ?>
								<select class="form-select form-select-sm" data-bind="options: $root.themeOptions, optionsText: (i) => $root.t(i.label), optionsValue: 'name', value: values().theme"></select>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.list_threads', true, 'st-threads'); ?>
								<div class="form-check">
								<input class="form-check-input" type="checkbox" id="st-threads" data-bind="checked: values().list_threads">
							</div>
							<div class="form-text" data-bind="visible: $root.messageList.threadsSupported() === false" style="display:none"><?= $t('settings.list_threads_unsupported') ?></div>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.empty_trash_logout', false, 'st-empty-trash'); ?>
								<div class="form-check">
								<input class="form-check-input" type="checkbox" id="st-empty-trash" data-bind="checked: values().empty_trash_on_logout">
							</div>
					<?php $sRowEnd(); ?>
					<?php $sRow('settings.empty_junk_logout', false, 'st-empty-junk'); ?>
								<div class="form-check">
								<input class="form-check-input" type="checkbox" id="st-empty-junk" data-bind="checked: values().empty_junk_on_logout">
							</div>
					<?php $sRowEnd(); ?>
				</div>
				<button class="btn btn-primary btn-sm" data-bind="click: saveSettings"><?= $t('common.save') ?></button>
			</div></div>
		</div>

