	<!-- Modale de composition -->
	<div class="modal fade" id="compose-modal" tabindex="-1" data-bind="with: compose">
		<div class="modal-dialog modal-lg"
			data-bind="style: { width: composeW() ? composeW() + 'px' : '',
				maxWidth: composeW() ? 'calc(100vw - 32px)' : '' }">
			<div class="modal-content"
				data-bind="style: { height: composeH() ? composeH() + 'px' : '' },
					css: { 'mx-dropzone': dropActive },
					event: { dragenter: onDragEnter, dragover: onDragOver, dragleave: onDragLeave, drop: onDrop, paste: onPaste }">
				<div class="compose-drop-hint" data-bind="visible: dropActive" style="display:none">
					<i class="fa-solid fa-paperclip fa-2x mb-2"></i>
					<span><?= $t('compose.drop_hint') ?></span>
				</div>
				<div class="modal-header">
					<h5 class="modal-title"><?= $t('app.new_message') ?></h5>
					<div class="ms-auto me-2 d-flex align-items-center gap-2">
						<select class="form-select form-select-sm w-auto" style="display:none"
							data-bind="options: identities, optionsText: 'email', optionsValue: 'email',
								value: identity, visible: identities().length > 1"></select>
						<div class="dropdown">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bs-toggle="dropdown"
								data-bs-auto-close="outside" aria-label="<?= $t('compose.options') ?>">
								<i class="fa-solid fa-ellipsis" data-bind="tooltip: 'compose.options'"></i>
							</button>
							<ul class="dropdown-menu dropdown-menu-end">
								<li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2"
									data-bind="checked: showCc, enable: !cc().length && !ccText()"> <?= $t('compose.cc') ?></label></li>
								<li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2"
									data-bind="checked: showBcc, enable: !bcc().length && !bccText()"> <?= $t('compose.bcc') ?></label></li>
								<li><hr class="dropdown-divider"></li>
								<li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2"
									data-bind="checked: priority"> <i class="fa-solid fa-exclamation me-1"></i><?= $t('compose.priority') ?></label></li>
								<li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-1"
									data-bind="checked: mdn"> <i class="fa-solid fa-receipt me-1"></i><?= $t('compose.mdn') ?></label></li>
								<li><hr class="dropdown-divider"></li>
								<li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2"
									data-bind="checked: pgpEncrypt"> <i class="fa-solid fa-lock me-1"></i><?= $t('compose.encrypt') ?><i class="fa-regular fa-circle-question help-icon ms-1" tabindex="0"
									data-bind="tooltip: 'compose.encrypt_help'"></i></label></li>
								<li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2"
									data-bind="checked: pgpSign"> <i class="fa-solid fa-pen-fancy me-1"></i><?= $t('compose.sign') ?><i class="fa-regular fa-circle-question help-icon ms-1" tabindex="0"
									data-bind="tooltip: 'compose.sign_help'"></i></label></li>
								<li><hr class="dropdown-divider"></li>
								<li class="dropdown-submenu">
									<!-- click noop : neutralise href="#" (sinon le routeur hash réagit) -->
									<a class="dropdown-item d-flex justify-content-between align-items-center" href="#"
										data-bind="click: () => {}">
										<span><i class="fa-solid fa-message me-2"></i><?= $t('compose.responses') ?></span>
										<i class="fa-solid fa-caret-left ms-3"></i>
									</a>
									<ul class="dropdown-menu">
										<!-- ko ifnot: $root.settings.responses().length -->
										<li><span class="dropdown-item-text text-muted"><?= $t('compose.responses_empty') ?></span></li>
										<!-- /ko -->
										<!-- ko foreach: $root.settings.responses -->
										<li><a class="dropdown-item" href="#" data-bind="click: $parent.applyResponse, text: name"></a></li>
										<!-- /ko -->
									</ul>
								</li>
							</ul>
						</div>
					</div>
					<button type="button" class="btn-close ms-0" data-bind="click: hide"></button>
				</div>
				<div class="modal-body">
					<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->

					<div data-bind="template: {name: 'addr-field-tpl', data: {
						field: 'to', inputId: 'compose-to-input', ph: 'compose.to',
						chips: to, text: toText, show: null }}"></div>
					<div data-bind="template: {name: 'addr-field-tpl', data: {
						field: 'cc', inputId: 'compose-cc-input', ph: 'compose.cc',
						chips: cc, text: ccText, show: showCc }}"></div>
					<div data-bind="template: {name: 'addr-field-tpl', data: {
						field: 'bcc', inputId: 'compose-bcc-input', ph: 'compose.bcc',
						chips: bcc, text: bccText, show: showBcc }}"></div>
					<div class="mb-2">
						<input class="form-control form-control-sm" placeholder="<?= $t('compose.subject') ?>" data-bind="value: subject">
					</div>
					<ul class="nav nav-tabs">
						<li class="nav-item"><a class="nav-link" href="#"
							data-bind="css:{active: tab()==='message'}, click: () => tab('message')"><?= $t('app.tab_message') ?></a></li>
						<li class="nav-item"><a class="nav-link" href="#"
							data-bind="css:{active: tab()==='attachments'}, click: () => tab('attachments')">
							<i class="fa-solid fa-paperclip"></i> <?= $t('app.attachments') ?>
							<span class="badge text-bg-secondary ms-1" style="display:none"
								data-bind="visible: attachments().length, text: attachments().length"></span></a></li>
						<li class="ms-auto d-flex align-items-end pb-1 gap-1">
							<label class="btn btn-sm btn-outline-secondary mb-0">
								<i class="fa-solid fa-paperclip"></i> <?= $t('compose.attach') ?>
								<input type="file" multiple hidden data-bind="event: { change: (d,e) => { const f = e.target, fs = [...f.files]; f.value = ''; upload(fs); } }">
							</label>
						</li>
					</ul>

					<div class="compose-tab compose-tab-msg" data-bind="visible: tab()==='message'" style="display:none">
						<textarea id="compose-body" data-bind="editor: html"></textarea>
					</div>

					<div class="compose-tab compose-tab-pj pt-2" data-bind="visible: tab()==='attachments'" style="display:none">
						<ul class="list-group list-group-flush" data-bind="foreach: attachments">
							<li class="list-group-item px-0">
								<div class="d-flex justify-content-between align-items-center">
									<span class="text-truncate">
										<i class="fa-solid fa-paperclip me-2"></i><span data-bind="text: name"></span>
										<span class="text-muted small ms-2" style="display:none"
											data-bind="visible: size, text: $parent.formatSize(size)"></span>
									</span>
									<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.removeAttachment">
										<i class="fa-solid fa-xmark"></i>
									</button>
								</div>
								<div class="progress mt-1" role="progressbar" style="display:none;height:0.9rem"
									aria-valuemin="0" aria-valuemax="100"
									data-bind="visible: uploading, attr: { 'aria-valuenow': progress, 'aria-label': name }">
									<div class="progress-bar" data-bind="style: { width: progress() + '%' }, text: progress() + '%'"></div>
								</div>
							</li>
						</ul>
						<div class="text-muted small py-3 text-center" style="display:none"
							data-bind="visible: !attachments().length"><?= $t('compose.no_attachments') ?></div>
					</div>
				</div>
				<div class="modal-footer">
					<span class="small text-muted me-auto" style="display:none"
						data-bind="visible: savedAt, text: savedAt() ? $root.t('compose.autosaved_at', { v: savedAt().toLocaleTimeString().slice(0,5) }) : ''"></span>
					<button class="btn btn-sm btn-outline-secondary" data-bind="click: saveDraft, disable: sending() || uploadPending()"><?= $t('compose.draft') ?></button>
					<button class="btn btn-sm btn-primary" data-bind="click: send, disable: sending() || uploadPending()">
						<span data-bind="visible: !sending()"><i class="fa-solid fa-paper-plane"></i> <?= $t('compose.send') ?></span>
						<span data-bind="visible: sending" style="display:none"><span class="spinner-border spinner-border-sm"></span> <?= $t('compose.sending') ?></span>
					</button>
				</div>
				<div class="modal-resize-grip" aria-hidden="true"
					data-bind="modalResize:
						{ w: composeW, h: composeH, minW: 480, minH: 360, save: saveComposeSize },
						tooltip: 'app.resize'"></div>
			</div>
		</div>
	</div>

	<!-- Modale source du message -->
	<div class="modal fade" id="source-modal" tabindex="-1" data-bind="with: messageView">
		<div class="modal-dialog modal-xl">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title"><?= $t('app.view_source') ?></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<pre class="font-monospace small mb-0" style="max-height:70vh;overflow:auto"
						data-bind="text: sourceText"></pre>
				</div>
			</div>
		</div>
	</div>

	<!-- Modale d'aperçu d'une pièce jointe (image, PDF, texte). -->
	<div class="modal fade" id="preview-modal" tabindex="-1" data-bind="with: messageView">
		<div class="modal-dialog modal-xl">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" data-bind="text: previewName"></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body text-center">
					<img class="img-fluid" style="max-height:75vh;display:none" alt=""
						data-bind="visible: previewType() === 'image', attr: { src: previewType() === 'image' ? previewUrl() : '' }">
					<iframe style="width:100%;height:75vh;border:0;display:none" title=""
						data-bind="visible: previewType() === 'pdf', attr: { src: previewType() === 'pdf' ? previewUrl() : '' }"></iframe>
					<pre class="font-monospace small mb-0 text-start" style="max-height:75vh;overflow:auto;display:none"
						data-bind="visible: previewType() === 'text', text: previewText"></pre>
					<!-- Aperçu .eml : en-têtes + corps sanitisé + PJ imbriquées. -->
					<div class="text-start" style="display:none"
						data-bind="visible: previewType() === 'eml'">
						<!-- ko if: previewEml() -->
						<div class="small text-muted border-bottom pb-1 mb-2" data-bind="with: previewEml">
							<div data-bind="visible: from && from.length">
								<strong class="text-body"><?= $t('app.from') ?></strong>
								<span data-bind="text: $parent.addrText(from)"></span></div>
							<div data-bind="visible: to && to.length">
								<strong class="text-body"><?= $t('app.to') ?></strong>
								<span data-bind="text: $parent.addrText(to)"></span></div>
							<div data-bind="visible: cc && cc.length">
								<strong class="text-body"><?= $t('app.cc') ?></strong>
								<span data-bind="text: $parent.addrText(cc)"></span></div>
							<div data-bind="visible: date">
								<span data-bind="text: $root.fmtTs(date)"></span></div>
						</div>
						<!-- /ko -->
						<div id="eml-preview-body" class="mail-body" style="max-height:60vh;overflow:auto"></div>
						<!-- ko if: previewEml() && previewEml().attachments.length -->
						<div class="d-flex flex-wrap gap-1 mt-2" data-bind="foreach: previewEml().attachments">
							<a class="btn btn-sm btn-outline-secondary"
								data-bind="attr: { href: $parent.emlPartUrl(n, 1) },
									text: name + (size ? ' (' + $parent.formatSize(size) + ')' : '')"></a>
							<!-- ko if: eml -->
							<button class="btn btn-sm btn-icon btn-outline-primary"
								data-bind="click: () => $parent.loadEml(sub), tooltip: 'app.preview'">
								<i class="fa-solid fa-magnifying-glass"></i>
							</button>
							<!-- /ko -->
						</div>
						<!-- /ko -->
					</div>
				</div>
				<div class="modal-footer">
					<a class="btn btn-sm btn-outline-primary" download
						data-bind="attr: { href: previewUrl() }"><i class="fa-solid fa-download"></i> <?= $t('common.download') ?></a>
				</div>
			</div>
		</div>
	</div>

	<!-- Modale des options de recherche : champs combinés en ET avec le texte libre.
	     Le brouillon vit dans les observables > conservé à la fermeture. -->
	<div class="modal fade" id="search-modal" tabindex="-1" data-bind="with: messageList">
		<div class="modal-dialog">
			<form class="modal-content" data-bind="submit: applySearch">
				<div class="modal-header">
					<h5 class="modal-title"><?= $t('app.search.advanced') ?></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<div class="row g-2 mb-3">
						<div class="col-6">
							<label class="form-label form-label-sm mb-1" for="mx-search-from"><?= $t('app.search.from') ?></label>
							<input type="text" class="form-control form-control-sm" id="mx-search-from" data-bind="value: searchFrom">
						</div>
						<div class="col-6">
							<label class="form-label form-label-sm mb-1" for="mx-search-to"><?= $t('app.search.to') ?></label>
							<input type="text" class="form-control form-control-sm" id="mx-search-to" data-bind="value: searchTo">
						</div>
						<div class="col-6">
							<label class="form-label form-label-sm mb-1" for="mx-search-subject"><?= $t('app.search.subject') ?></label>
							<input type="text" class="form-control form-control-sm" id="mx-search-subject" data-bind="value: searchSubject">
						</div>
						<div class="col-6">
							<label class="form-label form-label-sm mb-1" for="mx-search-body"><?= $t('app.search.body') ?></label>
							<input type="text" class="form-control form-control-sm" id="mx-search-body" data-bind="value: searchBody">
						</div>
					</div>
					<div class="d-flex flex-wrap align-items-center column-gap-3 row-gap-2 mb-3">
						<div class="form-check">
							<input class="form-check-input" type="checkbox" id="mx-search-attach" data-bind="checked: searchAttach">
							<label class="form-check-label" for="mx-search-attach"><?= $t('app.search.attachment') ?></label>
						</div>
						<div class="form-check">
							<input class="form-check-input" type="checkbox" id="mx-search-unseen" data-bind="checked: searchUnseen">
							<label class="form-check-label" for="mx-search-unseen"><?= $t('app.search.unseen') ?></label>
						</div>
						<div class="form-check">
							<input class="form-check-input" type="checkbox" id="mx-search-flagged" data-bind="checked: searchFlagged">
							<label class="form-check-label" for="mx-search-flagged"><?= $t('app.search.flagged') ?></label>
						</div>
					</div>
					<div class="d-flex flex-wrap align-items-center column-gap-3 row-gap-2">
						<label class="d-flex align-items-center gap-1 mb-0 small" for="mx-search-since">
							<?= $t('app.search.since') ?>
							<input type="date" class="form-control form-control-sm w-auto" id="mx-search-since" data-bind="value: searchSince">
						</label>
						<label class="d-flex align-items-center gap-1 mb-0 small" for="mx-search-before">
							<?= $t('app.search.before') ?>
							<input type="date" class="form-control form-control-sm w-auto" id="mx-search-before" data-bind="value: searchBefore">
						</label>
						<label class="d-flex align-items-center gap-1 mb-0 small" for="mx-search-scope">
							<?= $t('app.search.scope') ?>
							<select class="form-select form-select-sm w-auto" id="mx-search-scope" data-bind="value: searchScope">
								<option value="folder"><?= $t('app.search.scope_folder') ?></option>
								<option value="all"><?= $t('app.search.scope_all') ?></option>
							</select>
						</label>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-sm btn-outline-secondary me-auto"
						data-bind="click: resetSearch"><?= $t('app.search.reset') ?></button>
					<button type="submit" class="btn btn-sm btn-primary"><?= $t('app.search.apply') ?></button>
				</div>
			</form>
		</div>
	</div>

	<!-- Modale script Sieve (création/édition) -->
	<div class="modal fade" id="filter-modal" tabindex="-1" data-bind="with: settings">
		<div class="modal-dialog modal-xl modal-dialog-scrollable">
			<div class="modal-content" data-bind="with: editingFilter">
				<div class="modal-header">
					<h5 class="modal-title" data-bind="text: originalName()
						? $root.t('settings.filters.edit_script', { name: originalName() })
						: $root.t('settings.filters.new_script')"></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->
					<div class="d-flex gap-2 align-items-end mb-3">
						<div class="flex-grow-1">
							<label class="form-label form-label-sm mb-1"><?= $t('settings.script_name') ?></label>
							<input class="form-control form-control-sm" data-bind="value: name">
						</div>
						<div class="btn-group btn-group-sm text-nowrap" data-bind="visible: managed" style="display:none">
							<button class="btn btn-outline-secondary" data-bind="click: () => $parent.filterMode('assistant'), css: { active: $parent.filterMode() === 'assistant' }"><?= $t('settings.filters.mode_assistant') ?></button>
							<button class="btn btn-outline-secondary" data-bind="click: () => $parent.filterMode('source'), css: { active: $parent.filterMode() === 'source' }"><?= $t('settings.filters.mode_source') ?></button>
						</div>
					</div>

					<!-- Assistant : règles compilées en Sieve par le serveur -->
					<div data-bind="visible: managed && $parent.filterMode() === 'assistant'" style="display:none">
						<div data-bind="foreach: { data: rules, as: 'rule' }">
							<div class="card mb-2"><div class="card-body py-2 px-3">
								<div class="d-flex align-items-center gap-2 mb-2">
									<span class="text-muted small"><?= $t('settings.filters.if_label') ?></span>
									<select class="form-select form-select-sm w-auto" data-bind="value: rule.match">
										<option value="all"><?= $t('settings.filters.match_all') ?></option>
										<option value="any"><?= $t('settings.filters.match_any') ?></option>
									</select>
									<button class="btn btn-sm btn-icon btn-outline-danger ms-auto" data-bind="click: () => $parent.rules.remove(rule)"><i class="fa-solid fa-trash"></i></button>
								</div>
								<div data-bind="foreach: { data: rule.conditions, as: 'cond' }">
									<div class="d-flex flex-wrap gap-1 mb-1 align-items-center">
										<select class="form-select form-select-sm w-auto" data-bind="value: cond.field, options: $parents[2].filterFields, optionsValue: 'value', optionsText: o => $root.t(o.key)"></select>
										<input class="form-control form-control-sm" style="width:9rem" placeholder="<?= $t('settings.filters.header_name') ?>" data-bind="value: cond.header, visible: cond.field() === 'header'">
										<select class="form-select form-select-sm w-auto" data-bind="value: cond.op, options: $parents[2].filterOps, optionsValue: 'value', optionsText: o => $root.t(o.key)"></select>
										<input class="form-control form-control-sm flex-grow-1" style="min-width:8rem" placeholder="<?= $t('settings.filters.cond_value') ?>" data-bind="value: cond.value">
										<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: () => rule.conditions.remove(cond)"><i class="fa-solid fa-xmark"></i></button>
									</div>
								</div>
								<div class="text-muted small my-1"><?= $t('settings.filters.then_label') ?></div>
								<div data-bind="foreach: { data: rule.actions, as: 'act' }">
									<div class="d-flex flex-wrap gap-1 mb-1 align-items-center">
										<select class="form-select form-select-sm w-auto" data-bind="value: act.type, options: $parents[2].filterActions, optionsValue: 'value', optionsText: o => $root.t(o.key)"></select>
										<!-- ko if: $parents[2].filterArgKind(act.type()) === 'folder' -->
										<select class="form-select form-select-sm flex-grow-1" style="min-width:8rem" data-bind="value: act.arg, options: $parents[2].filterFolders, optionsValue: 'value', optionsText: 'label'"></select>
										<!-- /ko -->
										<!-- ko if: $parents[2].filterArgKind(act.type()) === 'email' -->
										<input class="form-control form-control-sm flex-grow-1" style="min-width:8rem" placeholder="<?= $t('settings.filters.act_email') ?>" data-bind="value: act.arg">
										<!-- /ko -->
										<!-- ko if: $parents[2].filterArgKind(act.type()) === 'text' -->
										<input class="form-control form-control-sm flex-grow-1" style="min-width:8rem" placeholder="<?= $t('settings.filters.act_message') ?>" data-bind="value: act.arg">
										<!-- /ko -->
										<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: () => rule.actions.remove(act)"><i class="fa-solid fa-xmark"></i></button>
									</div>
								</div>
								<div class="d-flex gap-1 mt-1">
									<button class="btn btn-sm btn-outline-secondary" data-bind="click: () => $parents[1].addFilterCond(rule)"><?= $t('settings.filters.add_condition') ?></button>
									<button class="btn btn-sm btn-outline-secondary" data-bind="click: () => $parents[1].addFilterAction(rule)"><?= $t('settings.filters.add_action') ?></button>
								</div>
							</div></div>
						</div>
						<button class="btn btn-sm btn-outline-secondary" data-bind="click: $parent.addFilterRule"><?= $t('settings.filters.add_rule') ?></button>
						<button class="btn btn-sm btn-outline-secondary ms-1" data-bind="click: $parent.previewFilter"><?= $t('settings.filters.view_source') ?></button>
						<textarea class="form-control font-monospace mt-2" rows="10" readonly spellcheck="false"
							data-bind="value: $parent.compiledSource, visible: $parent.compiledSource" style="display:none"></textarea>
					</div>

					<!-- Source brute (script externe ou mode source) -->
					<textarea class="form-control font-monospace" rows="14" spellcheck="false"
						placeholder="require [&quot;fileinto&quot;];&#10;if header :contains &quot;Subject&quot; &quot;SPAM&quot; { fileinto &quot;Junk&quot;; }"
						data-bind="value: source, visible: $parent.filterMode() === 'source' || !managed"></textarea>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-sm btn-outline-danger me-auto"
						data-bind="click: $parent.deleteFilter, visible: originalName() && !active()" style="display:none"><?= $t('common.delete') ?></button>
					<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $t('common.cancel') ?></button>
					<button type="button" class="btn btn-sm btn-primary" data-bind="click: $parent.saveFilter"><?= $t('common.save') ?></button>
				</div>
			</div>
		</div>
	</div>

	<!-- Modale détails d'une session "se souvenir de moi" -->
	<div class="modal fade" id="session-modal" tabindex="-1" data-bind="with: settings">
		<div class="modal-dialog modal-dialog-scrollable">
			<div class="modal-content" data-bind="with: sessionDetail">
				<div class="modal-header">
					<h5 class="modal-title"><?= $t('settings.session_details') ?>
						<span class="badge text-bg-primary ms-1" style="display:none" data-bind="visible: current"><?= $t('settings.session_current') ?></span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<dl class="row mb-0">
						<dt class="col-sm-4"><?= $t('settings.session_agent') ?></dt>
						<dd class="col-sm-8" data-bind="text: $parent.agentInfo(agent)"></dd>
						<dt class="col-sm-4"><?= $t('settings.session_user_agent') ?></dt>
						<dd class="col-sm-8 small font-monospace text-break" data-bind="text: agent || '-'"></dd>
						<dt class="col-sm-4"><?= $t('settings.session_created_ip') ?></dt>
						<dd class="col-sm-8" data-bind="text: ip || '-'"></dd>
						<dt class="col-sm-4"><?= $t('settings.session_last_ip') ?></dt>
						<dd class="col-sm-8" data-bind="text: last_ip || ip || '-'"></dd>
						<dt class="col-sm-4"><?= $t('settings.session_created') ?></dt>
						<dd class="col-sm-8" data-bind="text: $parent.fmtTs(created_at)"></dd>
						<dt class="col-sm-4"><?= $t('settings.session_last_used') ?></dt>
						<dd class="col-sm-8" data-bind="text: last_used_at ? $parent.fmtTs(last_used_at) : '-'"></dd>
						<dt class="col-sm-4"><?= $t('settings.session_expires') ?></dt>
						<dd class="col-sm-8" data-bind="text: $parent.fmtTs(expires_at)"></dd>
					</dl>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-sm btn-outline-danger me-auto"
						data-bind="click: $parent.deleteSession"><?= $t('settings.session_revoke') ?></button>
					<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $t('common.close') ?></button>
				</div>
			</div>
		</div>
	</div>

	<!-- Modale identité (redimensionnable via la poignée bas-droite) -->
	<div class="modal fade" id="identity-modal" tabindex="-1" data-bind="with: settings">
		<div class="modal-dialog"
			data-bind="style: { width: identW() ? identW() + 'px' : '',
				maxWidth: identW() ? 'calc(100vw - 32px)' : '' }">
			<div class="modal-content" data-bind="with: editingIdentity,
				style: { height: identH() ? identH() + 'px' : '' }">
				<div class="modal-header">
					<h5 class="modal-title" data-bind="text: id
						? $root.t('settings.identity_edit')
						: $root.t('settings.identity_new')"></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<div class="row g-2 mb-2">
						<div class="col-md-4"><input id="identity-name" class="form-control" placeholder="<?= $t('settings.display_name') ?>" data-bind="value: name"></div>
						<div class="col-md-4"><input class="form-control" placeholder="Email" data-bind="value: email"></div>
						<div class="col-md-4"><input class="form-control" placeholder="<?= $t('settings.reply_to_opt') ?>" data-bind="value: reply_to"></div>
					</div>
					<label class="form-label small mb-1"><?= $t('settings.signature') ?> <i class="fa-regular fa-circle-question help-icon" tabindex="0"
						data-bind="tooltip: { text: 'settings.signature_caret_help', icon: 'fa-regular fa-bookmark' }"></i></label>
					<textarea id="signature-editor" data-bind="signatureEditor: signature"></textarea>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $t('common.cancel') ?></button>
					<button type="button" class="btn btn-sm btn-primary" data-bind="click: $parent.saveIdentity"><?= $t('common.save') ?></button>
				</div>
				<div class="modal-resize-grip" aria-hidden="true"
					data-bind="modalResize:
						{ w: $parent.identW, h: $parent.identH, minW: 480, minH: 400,
							save: $parent.saveIdentitySize },
						tooltip: 'app.resize'"></div>
			</div>
		</div>
	</div>

	<!-- Modale contact (ajout/édition) -->
	<div class="modal fade" id="contact-modal" tabindex="-1" data-bind="with: settings">
		<div class="modal-dialog">
			<div class="modal-content" data-bind="with: editingContact">
				<div class="modal-header">
					<h5 class="modal-title" data-bind="text: id
						? $root.t('settings.contact_edit')
						: $root.t('settings.contact_new')"></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<div class="mb-2"><input id="contact-name" class="form-control" placeholder="<?= $t('common.name') ?>" data-bind="value: name"></div>
					<div class="mb-2"><input class="form-control" placeholder="<?= $t('settings.emails_csv') ?>" data-bind="value: emails"></div>
					<div class="mb-2"><input class="form-control" placeholder="<?= $t('settings.groups_csv') ?>" data-bind="value: categories"></div>
					<div class="row g-2 mb-2">
						<div class="col-6"><input type="tel" class="form-control" placeholder="<?= $t('settings.contact_tel') ?>" data-bind="value: tel"></div>
						<div class="col-6"><input class="form-control" placeholder="<?= $t('settings.contact_org') ?>" data-bind="value: org"></div>
						<div class="col-6"><input class="form-control" placeholder="<?= $t('settings.contact_nick') ?>" data-bind="value: nick"></div>
						<div class="col-6"><input type="url" class="form-control" placeholder="<?= $t('settings.contact_url') ?>" data-bind="value: url"></div>
						<div class="col-6"><label class="form-label form-label-sm mb-1"><?= $t('settings.contact_bday') ?></label><input type="date" class="form-control" data-bind="value: bday"></div>
					</div>
					<div><textarea class="form-control" rows="2" placeholder="<?= $t('settings.contact_note') ?>" data-bind="value: note"></textarea></div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= $t('common.cancel') ?></button>
					<button type="button" class="btn btn-sm btn-primary" data-bind="click: $parent.saveContact"><?= $t('common.save') ?></button>
				</div>
			</div>
		</div>
	</div>

	<!-- Aide raccourcis clavier (touche ?) -->
	<div class="modal fade" id="shortcuts-modal" tabindex="-1">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title"><?= $t('app.shortcuts') ?></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
				</div>
				<div class="modal-body">
					<table class="table table-sm mb-0">
						<tbody>
							<tr><td class="text-nowrap"><kbd>↑</kbd> <kbd>↓</kbd> / <kbd>k</kbd> <kbd>j</kbd></td><td><?= $t('app.shortcuts.nav') ?></td></tr>
							<tr><td><kbd>x</kbd></td><td><?= $t('app.shortcuts.check') ?></td></tr>
							<tr><td><kbd><?= $t('app.shortcuts.key_delete') ?></kbd></td><td><?= $t('app.shortcuts.delete') ?></td></tr>
							<tr><td><kbd>r</kbd> / <kbd>a</kbd></td><td><?= $t('app.shortcuts.reply') ?></td></tr>
							<tr><td><kbd>f</kbd></td><td><?= $t('app.shortcuts.forward') ?></td></tr>
							<tr><td><kbd>e</kbd></td><td><?= $t('app.shortcuts.archive') ?></td></tr>
							<tr><td><kbd>!</kbd></td><td><?= $t('app.shortcuts.spam') ?></td></tr>
							<tr><td><kbd>s</kbd></td><td><?= $t('app.shortcuts.flag') ?></td></tr>
							<tr><td><kbd>u</kbd></td><td><?= $t('app.shortcuts.unread') ?></td></tr>
							<tr><td><kbd>m</kbd></td><td><?= $t('app.shortcuts.move') ?></td></tr>
							<tr><td><kbd>c</kbd></td><td><?= $t('app.shortcuts.compose') ?></td></tr>
							<tr><td><kbd>/</kbd></td><td><?= $t('app.shortcuts.search') ?></td></tr>
							<tr><td><kbd><?= $t('app.shortcuts.key_escape') ?></kbd></td><td><?= $t('app.shortcuts.escape') ?></td></tr>
							<tr><td><kbd>Ctrl</kbd>+<kbd><?= $t('app.shortcuts.key_enter') ?></kbd></td><td><?= $t('app.shortcuts.send') ?></td></tr>
							<tr><td><kbd>?</kbd></td><td><?= $t('app.shortcuts.help') ?></td></tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
