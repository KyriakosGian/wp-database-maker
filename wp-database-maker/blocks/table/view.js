/**
 * WordPress 7.x Interactivity API View Module for `wpdm/table`.
 *
 * Enhances search, column sorting, and pagination with client-side router navigation
 * (no full page reload) while falling back gracefully to standard browser navigation.
 */
import { store, getContext } from '@wordpress/interactivity';

async function navigateRegion(url, context) {
	context.isLoading = true;
	try {
		const { actions: routerActions } = await import('@wordpress/interactivity-router');
		await routerActions.navigate(url);
	} catch (e) {
		window.location.href = url;
	} finally {
		context.isLoading = false;
	}
}

store('wpdm/table', {
	actions: {
		*navigate(event) {
			const link = event.target.closest('a');
			if (!link || !link.href) {
				return;
			}
			event.preventDefault();
			const context = getContext();
			yield navigateRegion(link.href, context);
		},

		*handleSearch(event) {
			event.preventDefault();
			const form = event.target;
			const context = getContext();
			const formData = new FormData(form);
			const url = new URL(window.location.href);

			// Clear previous search/pagination state before applying form parameters.
			url.searchParams.delete('wpdm_paged');
			url.searchParams.delete('wpdm_search');

			for (const [key, value] of formData.entries()) {
				if (typeof value === 'string') {
					if (value !== '') {
						url.searchParams.set(key, value);
					} else {
						url.searchParams.delete(key);
					}
				}
			}

			yield navigateRegion(url.toString(), context);
		},

		*handlePagination(event) {
			event.preventDefault();
			const form = event.target;
			const submitter = event.submitter;
			const context = getContext();
			const url = new URL(window.location.href);
			const formData = new FormData(form);

			for (const [key, value] of formData.entries()) {
				if (typeof value === 'string' && value !== '') {
					url.searchParams.set(key, value);
				}
			}

			if (submitter && submitter.name && submitter.value) {
				url.searchParams.set(submitter.name, submitter.value);
			}

			yield navigateRegion(url.toString(), context);
		},
	},
});
