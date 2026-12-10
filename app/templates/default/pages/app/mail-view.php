		<!-- Colonne lecture -->
		<section class="reader-pane bg-white" data-bind="with: messageView">
			<div class="text-center text-muted p-5" data-bind="visible: !message() && !loading() && $root.messageList.checkedCount() <= 1" style="display:none">
				<i class="fa-regular fa-envelope-open fa-3x mb-3"></i>
				<p><?= $t('app.select_message') ?></p>
			</div>
			<div class="text-center text-muted p-5" data-bind="visible: $root.messageList.checkedCount() > 1 && !loading()" style="display:none">
				<i class="fa-regular fa-square-check fa-3x mb-3"></i>
				<p data-bind="text: $root.t('app.selected_count', { n: $root.messageList.checkedCount() })"></p>
			</div>
			<div class="text-center p-5" data-bind="visible: loading" style="display:none">
				<span class="spinner-border"></span>
			</div>
			<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->

			<div data-bind="visible: message() && !loading() && $root.messageList.checkedCount() <= 1, with: message" style="display:none">
				<div class="d-flex justify-content-between align-items-start mb-3">
					<div>
						<h5 class="mb-1" data-bind="text: subject"></h5>
						<div class="small text-muted">
							<div class="d-flex align-items-center gap-2">
								<img data-bind="visible: $parent.avatarSrc, attr: { src: $parent.avatarSrc }"
									style="width:32px;height:32px;border-radius:6px" alt="" width="32" height="32">
								<span><?= $t('app.from') ?> <span data-bind="text: $parent.headerText('from')"></span></span>
							</div>
							<div><?= $t('app.to') ?> <span data-bind="text: $parent.headerText('to')"></span></div>
							<div data-bind="visible: cc && cc.length" style="display:none"><?= $t('app.cc') ?> <span data-bind="text: $parent.headerText('cc')"></span></div>
							<div data-bind="text: $root.fmtTs(date)"></div>
						</div>
					</div>
					<div class="d-flex flex-column align-items-end align-self-stretch gap-1">
						<div class="btn-group btn-group-sm">
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: $parent.prevMessage, disable: !$parent.hasPrev()">
								<i class="fa-solid fa-chevron-left" data-bind="tooltip: 'app.msg_prev'"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: $parent.nextMessage, disable: !$parent.hasNext()">
								<i class="fa-solid fa-chevron-right" data-bind="tooltip: 'app.msg_next'"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: () => $root.compose.openReply($data,
									($root.userSettings?.msg_default_action || 'reply') === 'reply_all'),
									tooltip: 'app.reply'">
								<i class="fa-solid" data-bind="css: ($root.userSettings?.msg_default_action || 'reply') === 'reply_all' ? 'fa-reply-all' : 'fa-reply'"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: () => $root.compose.openReply($data, true), tooltip: 'app.reply_all'">
								<i class="fa-solid fa-reply-all"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: () => $root.compose.openForward($data), tooltip: 'app.forward'">
								<i class="fa-solid fa-share"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bind="click: $parent.toggleFlag,
									tooltip: isFlagged() ? 'app.mark_unflagged' : 'app.mark_flagged'">
								<i class="fa-star" data-bind="css: isFlagged() ? 'fa-solid text-warning' : 'fa-regular'"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.toggleSpam, tooltip: $parent.spamLabel()"><i class="fa-solid fa-shield-halved"></i></button>
							<!-- ko if: $root.features().dangerous_actions !== false -->
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.deleteMessage, tooltip: 'common.delete'">
								<i class="fa-solid fa-trash text-danger"></i>
							</button>
							<!-- /ko -->
							<button class="btn btn-sm btn-icon btn-outline-secondary" style="display:none"
								data-bind="visible: !!unsubscribe, click: $parent.unsubscribe, tooltip: 'app.unsubscribe'">
								<i class="fa-solid fa-user-xmark"></i>
							</button>
							<button class="btn btn-sm btn-icon btn-outline-secondary"
								data-bs-toggle="dropdown"
								data-bs-popper-config='{"strategy":"fixed"}'
								aria-label="<?= $t('app.more_actions') ?>">
								<i class="fa-solid fa-ellipsis" data-bind="tooltip: 'app.more_actions'"></i>
							</button>
							<ul class="dropdown-menu dropdown-menu-end">
								<li><a class="dropdown-item" href="#" data-bind="click: () => $root.compose.openForward($data, true)"><i class="fa-solid fa-paperclip me-2"></i><?= $t('app.forward_attach') ?></a></li>
								<li><a class="dropdown-item" href="#" data-bind="click: () => $root.compose.openAsNew($data)"><i class="fa-solid fa-pen-to-square me-2"></i><?= $t('app.edit_as_new') ?></a></li>
								<li><a class="dropdown-item" href="#" data-bind="click: $parent.moveWithPicker"><i class="fa-solid fa-file-export me-2"></i><?= $t('app.move_to') ?></a></li>
								<li><a class="dropdown-item" href="#" data-bind="click: $parent.copyWithPicker"><i class="fa-solid fa-copy me-2"></i><?= $t('app.copy_to') ?></a></li>
								<li style="display:none" data-bind="visible: $root.features().sieve"><a class="dropdown-item" href="#" data-bind="click: $parent.createFilter"><i class="fa-solid fa-filter me-2"></i><?= $t('app.create_filter') ?></a></li>
								<li><a class="dropdown-item" href="#" data-bind="click: $parent.bounce"><i class="fa-solid fa-share-from-square me-2"></i><?= $t('app.bounce') ?></a></li>
								<li style="display:none"
									data-bind="visible: $root.folderList.archiveFolder() && folder !== $root.folderList.archiveFolder().fullName"><a class="dropdown-item" href="#"
									data-bind="click: $parent.archive"><i class="fa-solid fa-box-archive me-2"></i><?= $t('app.archive') ?></a></li>
								<li><a class="dropdown-item" href="#" data-bind="click: $parent.markUnread"><i class="fa-regular fa-envelope me-2"></i><?= $t('app.mark_unread') ?></a></li>
								<li><hr class="dropdown-divider"></li>
								<li><a class="dropdown-item" href="#" data-bind="click: $parent.printMessage"><i class="fa-solid fa-print me-2"></i><?= $t('app.print') ?></a></li>
								<li><a class="dropdown-item" data-bind="attr: { href: $parent.rawUrl() }"><i class="fa-solid fa-download me-2"></i><?= $t('app.download_eml') ?></a></li>
								<li><a class="dropdown-item" href="#" data-bind="click: $parent.showSource"><i class="fa-solid fa-code me-2"></i><?= $t('app.view_source') ?></a></li>
							</ul>
						</div>
						<!-- Verdict anti-spoofing : bouclier coloré par niveau, détail en tooltip -->
						<i class="fa-solid fa-shield-halved fa-2x mt-auto" tabindex="0" style="display:none"
							data-bind="visible: !!$parent.security(), css: $parent.securityIconCss,
								attr: { 'aria-label': $parent.securityTip },
								tooltip: { text: $parent.securityTip, placement: 'left', pre: true }"></i>
					</div>
				</div>

				<ul class="nav nav-tabs mb-2" data-bind="visible: attachments && attachments.length" style="display:none">
					<li class="nav-item"><a class="nav-link" href="#"
						data-bind="css:{active: $parent.tab()==='message'}, click: () => $parent.tab('message')"><?= $t('app.tab_message') ?></a></li>
					<li class="nav-item"><a class="nav-link" href="#"
						data-bind="css:{active: $parent.tab()==='attachments'}, click: () => $parent.tab('attachments')">
						<i class="fa-solid fa-paperclip"></i> <?= $t('app.attachments') ?>
						<span class="badge text-bg-secondary ms-1" data-bind="text: attachments.length"></span></a></li>
				</ul>

				<div class="mb-2" data-bind="visible: $parent.tab()==='attachments'" style="display:none">
					<a class="btn btn-sm btn-outline-primary mb-2" style="display:none"
						data-bind="visible: attachments && attachments.length > 1,
							attr: { href: $parent.attachmentsZipUrl() }">
						<i class="fa-solid fa-file-zipper"></i> <?= $t('app.download_all') ?></a>
					<div class="table-responsive">
					<table class="table table-hover table-sm align-middle mb-0" style="table-layout:fixed">
						<thead class="table-light"><tr>
							<th><?= $t('common.name') ?></th>
							<th class="text-end" style="width:5.5rem"><?= $t('common.size') ?></th>
							<th class="text-end" style="width:6.5rem"><?= $t('common.actions') ?></th>
						</tr></thead>
						<tbody data-bind="foreach: attachments">
							<tr>
								<td class="text-truncate" data-bind="attr: { title: name }, text: name"></td>
								<td class="text-end text-muted"
									data-bind="text: size ? $parents[1].formatSize(size) : ''"></td>
								<td><div class="d-flex gap-1 justify-content-end">
									<!-- ko if: $root.features().ics_viewer
										&& (mime === 'text/calendar' || /\.ics$/i.test(name || '')) -->
									<button class="btn btn-sm btn-icon btn-outline-primary"
										data-bind="click: () => $parents[1].previewIcs($data), tooltip: 'plugin.ics-viewer.title'">
										<i class="fa-solid fa-calendar-days"></i>
									</button>
									<!-- /ko -->
									<!-- ko if: $root.features().vcf_viewer
										&& (mime === 'text/vcard' || mime === 'text/x-vcard' || /\.vcf$/i.test(name || '')) -->
									<button class="btn btn-sm btn-icon btn-outline-primary"
										data-bind="click: () => $parents[1].previewVcf($data), tooltip: 'plugin.vcf-viewer.title'">
										<i class="fa-solid fa-address-card"></i>
									</button>
									<!-- /ko -->
									<!-- ko if: $parents[1].isPreviewable($data) -->
									<button class="btn btn-sm btn-icon btn-outline-primary"
										data-bind="click: () => $parents[1].preview($data), tooltip: 'app.preview'">
										<i class="fa-solid fa-magnifying-glass"></i>
									</button>
									<!-- /ko -->
									<a class="btn btn-sm btn-icon btn-outline-secondary"
										data-bind="attr: { href: $parents[1].attachmentUrl($data) },
											tooltip: 'common.download'">
										<i class="fa-solid fa-download"></i>
									</a>
								</div></td>
							</tr>
						</tbody>
					</table>
					</div>
				</div>

				<div data-bind="visible: $parent.tab()==='message'" style="display:none">
					<div class="alert alert-info py-1 px-2 mb-2 small ko-flex justify-content-between align-items-center"
						data-bind="visible: $parent.imagesBlocked" style="display:none">
						<span><i class="fa-solid fa-image"></i> <?= $t('app.images_blocked') ?></span>
						<button class="btn btn-sm btn-outline-primary" style="display:none"
							data-bind="visible: $root.features().image_proxy, click: $parent.showRemoteImages"><?= $t('app.show') ?></button>
					</div>
					<div class="alert alert-warning py-1 px-2 mb-2 small ko-flex justify-content-between align-items-center"
						data-bind="visible: $parent.mdnBanner" style="display:none">
						<span><i class="fa-solid fa-receipt"></i> <?= $t('app.mdn_requested') ?></span>
						<span class="d-flex gap-1">
							<button class="btn btn-sm btn-outline-primary" data-bind="click: $parent.sendMdn"><?= $t('app.mdn_send') ?></button>
							<button class="btn btn-sm btn-outline-secondary" data-bind="click: $parent.dismissMdn"><?= $t('app.mdn_ignore') ?></button>
						</span>
					</div>
					<button class="btn btn-sm btn-outline-primary mb-2" data-bind="visible: $parent.isPgp(), click: $parent.decryptPgp" style="display:none">
						<i class="fa-solid fa-key"></i> <span data-bind="text: $parent.isPgpSigned() ? $root.t('app.verify_pgp') : $root.t('app.decrypt_pgp')"></span>
					</button>
					<button class="btn btn-sm btn-outline-secondary mb-2" data-bind="visible: $parent.message() && $parent.message().smimeSigned, click: $parent.verifySmime" style="display:none">
						<i class="fa-solid fa-certificate"></i> <span data-bind="text: $parent.smimeLabel"></span>
					</button>
					<pre class="border rounded p-3 bg-white" style="white-space:pre-wrap;display:none"
						data-bind="visible: $parent.decryptedText, text: $parent.decryptedText"></pre>
					<div id="mail-body" class="mail-body w-100 border rounded p-2" style="min-height:400px"
						data-bind="visible: !$parent.decryptedText()"></div>
				</div>
			</div>
		</section>
