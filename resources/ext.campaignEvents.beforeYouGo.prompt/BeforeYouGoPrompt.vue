<template>
	<cdx-popover
		v-model:open="isOpen"
		class="ext-campaignevents-beforeyougo-prompt"
		:title="title"
		:aria-label="title"
		use-close-button
		use-bottom-sheet="always"
		hide-backdrop
		@update:open="onUpdateOpen"
	>
		<p v-i18n-html:campaignevents-beforeyougo-text="[ collectionPage ]"></p>
		<!-- Our own footer, because the actions of the popover cannot have an icon. -->
		<template #footer>
			<div class="cdx-popover__footer__actions cdx-popover__footer__actions--vertical">
				<cdx-button
					class="ext-campaignevents-beforeyougo-prompt__save"
					weight="primary"
					action="progressive"
					@click="close( 'save' )"
				>
					<cdx-icon :icon="cdxIconBookmark"></cdx-icon>
					{{ $i18n( 'campaignevents-beforeyougo-save' ).text() }}
				</cdx-button>
				<cdx-button
					class="ext-campaignevents-beforeyougo-prompt__dismiss"
					@click="close( 'dismissed' )"
				>
					{{ $i18n( 'campaignevents-beforeyougo-dismiss' ).text() }}
				</cdx-button>
			</div>
		</template>
	</cdx-popover>
</template>

<script>
const { computed, defineComponent, ref } = require( 'vue' );
const { CdxButton, CdxIcon, CdxPopover } = require( './codex.js' );
const { cdxIconBookmark } = require( './icons.json' );

/**
 * When the user closes the prompt, it calls onClose with the reason:
 * - 'save': the user clicked "Add article".
 * - 'dismissed': the user closed the prompt in a different way, for example with "Not now", the
 *   close button, Escape or a click outside.
 */
// @vue/component
module.exports = exports = defineComponent( {
	name: 'BeforeYouGoPrompt',
	components: { CdxButton, CdxIcon, CdxPopover },
	props: {
		/** The ID of the Edit later list, or null if the list does not exist yet. */
		listId: {
			type: Number,
			default: null
		},
		/** Called one time, when the user closes the prompt, with the reason. */
		onClose: {
			type: Function,
			required: true
		}
	},
	setup( props ) {
		const isOpen = ref( true );
		const title = mw.msg( 'campaignevents-beforeyougo-title' );
		// Before the first save, the list can be missing. Then the link goes to all the
		// collections.
		const collectionPage = computed(
			() => props.listId === null ? 'Special:Saved' : 'Special:Saved/' + props.listId
		);
		let closed = false;

		/**
		 * @param {string} reason
		 */
		function close( reason ) {
			if ( closed ) {
				return;
			}
			closed = true;
			isOpen.value = false;
			props.onClose( reason );
		}

		/**
		 * @param {boolean} open
		 */
		function onUpdateOpen( open ) {
			if ( !open ) {
				close( 'dismissed' );
			}
		}

		return {
			isOpen,
			title,
			collectionPage,
			close,
			onUpdateOpen,
			cdxIconBookmark
		};
	}
} );
</script>
