/* Storekeep: task board and order-screen task box. */
( function ( $ ) {
	'use strict';

	var cfg = window.Storekeep || {};
	var t = cfg.i18n || {};
	var tasks = {};
	var $modal = $( '#storekeep-modal' );
	var $form = $( '#storekeep-form' );
	var afterSave = null;
	var lastFocus = null;

	function request( action, data ) {
		return $.post( cfg.ajax, $.extend( { action: 'storekeep_' + action, nonce: cfg.nonce }, data || {} ) )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					return $.Deferred().reject( res && res.data && res.data.message ? res.data.message : t.error );
				}
				return res.data;
			}, function ( xhr ) {
				var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				return $.Deferred().reject( msg || t.error );
			} );
	}

	function initials( name ) {
		return String( name || '' ).split( /\s+/ ).slice( 0, 2 ).map( function ( p ) {
			return p.charAt( 0 ).toUpperCase();
		} ).join( '' );
	}

	/* ---------- Modal ---------- */

	function openModal( task, defaults ) {
		task = task || {};
		defaults = defaults || {};
		lastFocus = document.activeElement;
		$form[ 0 ].reset();
		$( '#storekeep-modal-title' ).text( task.id ? t.editTask : t.newTask );
		$form.find( '[name=id]' ).val( task.id || '' );
		$form.find( '[name=object_type]' ).val( defaults.object_type || '' );
		$form.find( '[name=object_id]' ).val( defaults.object_id || '' );
		$form.find( '[name=title]' ).val( task.title || '' );
		$form.find( '[name=description]' ).val( task.description || '' );
		$form.find( '[name=status]' ).val( task.status || 'todo' );
		$form.find( '[name=priority]' ).val( task.priority || 'normal' );
		$form.find( '[name=assignee]' ).val( String( task.id ? task.assignee : ( defaults.assignee || 0 ) ) );
		$form.find( '[name=due_date]' ).val( task.due_date || '' );
		$( '#storekeep-delete' ).prop( 'hidden', ! task.id );
		$form.find( '.storekeep-error' ).prop( 'hidden', true );

		var $linked = $form.find( '.storekeep-linked' ).empty().prop( 'hidden', true );
		if ( task.link_url ) {
			$linked.append( $( '<span>' ).text( task.source_name + ': ' ) )
				.append( $( '<a>' ).attr( 'href', task.link_url ).text( task.link_label ) )
				.prop( 'hidden', false );
		}
		$modal.prop( 'hidden', false );
		$form.find( '[name=title]' ).trigger( 'focus' );
	}

	function closeModal() {
		$modal.prop( 'hidden', true );
		if ( lastFocus ) {
			$( lastFocus ).trigger( 'focus' );
		}
	}

	function showError( msg ) {
		$form.find( '.storekeep-error' ).text( msg ).prop( 'hidden', false );
	}

	$form.on( 'submit', function ( e ) {
		e.preventDefault();
		var data = {};
		$.each( $form.serializeArray(), function ( _, f ) {
			data[ f.name ] = f.value;
		} );
		var $btn = $form.find( '[type=submit]' ).prop( 'disabled', true );
		request( 'save_task', data ).then( function ( res ) {
			closeModal();
			if ( afterSave ) {
				afterSave( res.task );
			}
		}, showError ).always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	$( '#storekeep-cancel, #storekeep-x' ).on( 'click', closeModal );
	$modal.on( 'click', function ( e ) {
		if ( e.target === this ) {
			closeModal();
		}
	} );
	$( document ).on( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! $modal.prop( 'hidden' ) ) {
			closeModal();
		}
	} );
	$( '#storekeep-delete' ).on( 'click', function () {
		var id = $form.find( '[name=id]' ).val();
		if ( ! id || ! window.confirm( t.confirmDel ) ) {
			return;
		}
		request( 'delete_task', { id: id } ).then( function () {
			closeModal();
			if ( afterSave ) {
				afterSave( null, parseInt( id, 10 ) );
			}
		}, showError );
	} );

	/* ---------- Board ---------- */

	var $board = $( '#storekeep-board' );

	var sourceIcons = {
		manual: 'dashicons-edit',
		order: 'dashicons-cart',
		low_stock: 'dashicons-archive',
		out_of_stock: 'dashicons-warning',
		refund: 'dashicons-undo',
		review: 'dashicons-star-filled'
	};

	function avatar( task ) {
		if ( ! task.assignee_name ) {
			return $( '<span class="storekeep-avatar is-empty">' ).attr( 'title', t.unassigned )
				.append( $( '<span class="dashicons dashicons-admin-users" aria-hidden="true">' ) )
				.append( $( '<span class="screen-reader-text">' ).text( t.unassigned ) );
		}
		var $a = $( '<span class="storekeep-avatar">' ).attr( 'title', task.assignee_name )
			.append( $( '<span class="storekeep-initials" aria-hidden="true">' ).text( initials( task.assignee_name ) ) )
			.append( $( '<span class="screen-reader-text">' ).text( task.assignee_name ) );
		if ( task.avatar ) {
			$a.append( $( '<img alt="">' ).attr( 'src', task.avatar ) );
		}
		return $a;
	}

	function card( task ) {
		var $c = $( '<button type="button" class="storekeep-card">' )
			.addClass( 'storekeep-p-' + task.priority )
			.toggleClass( 'is-overdue', !! task.overdue )
			.attr( 'data-id', task.id );

		var $top = $( '<span class="storekeep-card-top">' );
		$top.append( $( '<span class="storekeep-type">' ).addClass( 'storekeep-type-' + task.source )
			.append( $( '<span class="dashicons" aria-hidden="true">' ).addClass( sourceIcons[ task.source ] || 'dashicons-edit' ) )
			.append( document.createTextNode( task.source_name ) ) );
		$top.append( $( '<span class="storekeep-badge">' ).addClass( 'storekeep-badge-' + task.priority ).text( task.priority_name ) );
		$c.append( $top );

		$c.append( $( '<span class="storekeep-card-title">' ).text( task.title ) );
		if ( task.link_label ) {
			$c.append( $( '<span class="storekeep-link">' )
				.append( $( '<span class="dashicons dashicons-admin-links" aria-hidden="true">' ) )
				.append( document.createTextNode( task.link_label ) ) );
		}

		var $foot = $( '<span class="storekeep-card-foot">' );
		$foot.append( task.due_label
			? $( '<span class="storekeep-due">' ).toggleClass( 'is-overdue', !! task.overdue )
				.append( $( '<span class="dashicons dashicons-calendar-alt" aria-hidden="true">' ) )
				.append( document.createTextNode( task.overdue ? t.overdue + ' · ' + task.due_label : task.due_label ) )
			: $( '<span>' ) );
		$foot.append( avatar( task ) );
		$c.append( $foot );
		return $c;
	}

	function stats() {
		var today = cfg.today;
		var s = { open: 0, overdue: 0, today: 0, done: 0 };
		$.each( tasks, function ( _, task ) {
			if ( 'done' === task.status ) {
				s.done++;
				return;
			}
			s.open++;
			if ( task.overdue ) {
				s.overdue++;
			}
			if ( task.due_date === today ) {
				s.today++;
			}
		} );
		$.each( s, function ( key, n ) {
			$( '[data-stat="' + key + '"]' ).text( n );
		} );
	}

	function render() {
		$board.find( '.storekeep-list' ).empty();
		var counts = {};
		$.each( tasks, function ( _, task ) {
			$board.find( '.storekeep-list[data-status="' + task.status + '"]' ).append( card( task ) );
			counts[ task.status ] = ( counts[ task.status ] || 0 ) + 1;
		} );
		stats();
		$board.find( '.storekeep-col' ).each( function () {
			var status = $( this ).data( 'status' );
			$( this ).find( '.storekeep-count' ).text( counts[ status ] || 0 );
			var $list = $( this ).find( '.storekeep-list' );
			if ( ! $list.children().length ) {
				$list.append( $( '<p class="storekeep-empty">' )
					.append( $( '<span class="dashicons dashicons-yes-alt" aria-hidden="true">' ) )
					.append( document.createTextNode( t.noTasks ) ) );
			}
		} );
	}

	function filters() {
		return {
			assignee: $( '#storekeep-f-assignee' ).val(),
			source: $( '#storekeep-f-source' ).val(),
			priority: $( '#storekeep-f-priority' ).val(),
			search: $( '#storekeep-f-search' ).val()
		};
	}

	function load() {
		$board.addClass( 'is-loading' );
		return request( 'get_tasks', filters() ).then( function ( res ) {
			tasks = {};
			// Keep server order (priority, then due date) with string keys.
			res.tasks.forEach( function ( task ) {
				tasks[ '_' + task.id ] = task;
			} );
			render();
		} ).always( function () {
			$board.removeClass( 'is-loading' );
		} );
	}

	if ( $board.length ) {
		afterSave = function () {
			load();
		};

		$board.find( '.storekeep-list' ).sortable( {
			connectWith: '.storekeep-list',
			items: '.storekeep-card',
			placeholder: 'storekeep-placeholder',
			tolerance: 'pointer',
			cancel: '',
			receive: function ( e, ui ) {
				var id = ui.item.data( 'id' );
				var status = $( this ).data( 'status' );
				var task = tasks[ '_' + id ];
				if ( task ) {
					task.status = status;
				}
				request( 'move_task', { id: id, status: status } ).then( function ( res ) {
					tasks[ '_' + id ] = res.task;
					render();
				}, function ( msg ) {
					window.alert( msg );
					load();
				} );
			}
		} );

		$board.on( 'click', '.storekeep-card', function () {
			var task = tasks[ '_' + $( this ).data( 'id' ) ];
			if ( task ) {
				openModal( task );
			}
		} );

		$( '#storekeep-add' ).on( 'click', function () {
			openModal( null, { assignee: cfg.me } );
		} );

		var timer;
		$( '#storekeep-f-assignee, #storekeep-f-source, #storekeep-f-priority' ).on( 'change', load );
		$( '#storekeep-f-search' ).on( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( load, 300 );
		} );

		load().then( function () {
			if ( cfg.openTask && tasks[ '_' + cfg.openTask ] ) {
				openModal( tasks[ '_' + cfg.openTask ] );
			}
		} );
	}

	/* ---------- Order screen box ---------- */

	var $box = $( '.storekeep-order-box' );
	if ( $box.length ) {
		var ctx = { object_type: $box.data( 'object-type' ), object_id: $box.data( 'object-id' ) };
		var orderTasks = {};
		var $list = $box.find( '.storekeep-order-list' );

		var loadOrder = function () {
			return request( 'get_tasks', ctx ).then( function ( res ) {
				orderTasks = {};
				$list.empty();
				if ( ! res.tasks.length ) {
					$list.append( $( '<li class="storekeep-empty">' ).text( t.noOrderTask ) );
				}
				res.tasks.forEach( function ( task ) {
					orderTasks[ task.id ] = task;
					var done = 'done' === task.status;
					var $li = $( '<li>' ).toggleClass( 'is-done', done );
					$li.append( $( '<input type="checkbox">' ).prop( 'checked', done ).attr( 'data-id', task.id )
						.attr( 'aria-label', done ? t.reopen : t.markDone ) );
					$li.append( $( '<button type="button" class="button-link storekeep-order-open">' ).attr( 'data-id', task.id ).text( task.title ) );
					var meta = [ task.assignee_name || t.unassigned ];
					if ( task.due_label ) {
						meta.push( task.due_label );
					}
					$li.append( $( '<span class="storekeep-order-meta">' ).toggleClass( 'is-overdue', !! task.overdue ).text( meta.join( ' · ' ) ) );
					$list.append( $li );
				} );
			} );
		};

		afterSave = loadOrder;
		$box.on( 'change', 'input[type=checkbox]', function () {
			request( 'move_task', { id: $( this ).data( 'id' ), status: this.checked ? 'done' : 'todo' } ).then( loadOrder );
		} );
		$box.on( 'click', '.storekeep-order-open', function () {
			openModal( orderTasks[ $( this ).data( 'id' ) ] );
		} );
		$box.on( 'click', '.storekeep-order-add', function () {
			openModal( null, $.extend( { assignee: cfg.me }, ctx ) );
		} );
		loadOrder();
	}
}( jQuery ) );
