/* global jQuery, wp, podstudioProduct */
( function ( $ ) {
	'use strict';

	var $panel = $( '#podstudio_product_data' );
	if ( ! $panel.length ) {
		return;
	}
	var $list = $panel.find( '.podstudio-zone-list' );
	var template = document.getElementById( 'podstudio-zone-template' );
	var counter = Date.now();

	function addCard( zone ) {
		var html = template.innerHTML.replace( /__INDEX__/g, String( counter++ ) );
		var $card = $( html.trim() );
		zone = zone || {};
		[ 'id', 'name', 'width_mm', 'height_mm', 'min_dpi', 'print_dpi', 'fee', 'placement', 'mesh' ].forEach( function ( f ) {
			if ( zone[ f ] !== undefined ) {
				$card.find( '[name$="[' + f + ']"]' ).val( zone[ f ] );
			}
		} );
		if ( zone.photo_id && zone.photo_url ) {
			setPhoto( $card, zone.photo_id, zone.photo_url );
		}
		setArea( $card, zone.area || { x: 0.2, y: 0.15, w: 0.6, h: 0.7 } );
		$list.append( $card );
		return $card;
	}

	function setPhoto( $card, id, url ) {
		$card.find( '.podstudio-photo-id' ).val( id );
		$card.find( '.podstudio-zone__stage img' ).attr( 'src', url );
		$card.find( '.podstudio-zone__photo' ).toggleClass( 'has-photo', Boolean( url ) );
	}

	/**
	 * The stage takes the photo's exact proportions: the print frame is stored in fractions of the photo,
	 * so a stretched preview would place it wrongly. Fits within 180 × 260 px.
	 */
	function fitStage( img ) {
		if ( ! img.naturalWidth ) {
			return;
		}
		var ratio = img.naturalWidth / img.naturalHeight;
		var width = Math.min( 180, 260 * ratio );
		$( img ).closest( '.podstudio-zone__stage' ).css( { width: width + 'px', aspectRatio: img.naturalWidth + ' / ' + img.naturalHeight } );
	}
	$panel.find( '.podstudio-zone__stage img' ).each( function () {
		if ( this.complete ) {
			fitStage( this );
		}
	} );
	$panel[ 0 ].addEventListener(
		'load',
		function ( e ) {
			if ( e.target.matches && e.target.matches( '.podstudio-zone__stage img' ) ) {
				fitStage( e.target );
			}
		},
		true
	);

	function getArea( $card ) {
		return {
			x: parseFloat( $card.find( '.podstudio-area-x' ).val() ) || 0,
			y: parseFloat( $card.find( '.podstudio-area-y' ).val() ) || 0,
			w: parseFloat( $card.find( '.podstudio-area-w' ).val() ) || 1,
			h: parseFloat( $card.find( '.podstudio-area-h' ).val() ) || 1,
		};
	}

	function setArea( $card, a ) {
		a.w = Math.max( 0.02, Math.min( a.w, 1 ) );
		a.h = Math.max( 0.02, Math.min( a.h, 1 ) );
		a.x = Math.max( 0, Math.min( a.x, 1 - a.w ) );
		a.y = Math.max( 0, Math.min( a.y, 1 - a.h ) );
		[ 'x', 'y', 'w', 'h' ].forEach( function ( k ) {
			$card.find( '.podstudio-area-' + k ).val( a[ k ].toFixed( 4 ) );
		} );
		$card.find( '.podstudio-zone__area' ).css( {
			left: a.x * 100 + '%',
			top: a.y * 100 + '%',
			width: a.w * 100 + '%',
			height: a.h * 100 + '%',
		} );
	}

	// Drag the frame to move it, drag the corner handle to resize it (pointer events: mouse, touch, pen).
	$panel.on( 'pointerdown', '.podstudio-zone__area', function ( e ) {
		var $card = $( this ).closest( '.podstudio-zone' );
		var $stage = $card.find( '.podstudio-zone__stage' );
		var rect = $stage[ 0 ].getBoundingClientRect();
		var start = getArea( $card );
		var resize = $( e.target ).hasClass( 'podstudio-zone__handle' );
		var sx = e.clientX;
		var sy = e.clientY;
		e.preventDefault();
		this.setPointerCapture( e.pointerId );
		var move = function ( ev ) {
			var dx = ( ev.clientX - sx ) / rect.width;
			var dy = ( ev.clientY - sy ) / rect.height;
			setArea( $card, resize ? { x: start.x, y: start.y, w: start.w + dx, h: start.h + dy } : { x: start.x + dx, y: start.y + dy, w: start.w, h: start.h } );
		};
		var up = function () {
			this.removeEventListener( 'pointermove', move );
			this.removeEventListener( 'pointerup', up );
		};
		this.addEventListener( 'pointermove', move );
		this.addEventListener( 'pointerup', up );
	} );

	$panel.on( 'click', '.podstudio-full-area', function () {
		setArea( $( this ).closest( '.podstudio-zone' ), { x: 0, y: 0, w: 1, h: 1 } );
	} );

	$panel.on( 'click', '.podstudio-pick-photo', function () {
		var $card = $( this ).closest( '.podstudio-zone' );
		var frame = wp.media( { title: podstudioProduct.choosePhoto, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			var url = att.sizes && att.sizes.large ? att.sizes.large.url : att.url;
			setPhoto( $card, att.id, url );
		} );
		frame.open();
	} );

	$panel.on( 'click', '.podstudio-add-zone', function () {
		addCard( { id: 'view' + ( $list.children().length + 1 ), name: '' } );
	} );

	$panel.on( 'click', '.podstudio-apply-preset', function () {
		var presets = $( this ).data( 'presets' ) || {};
		var type = $( '#podstudio_product_type' ).val();
		if ( $list.children().length && ! window.confirm( podstudioProduct.confirmPreset ) ) {
			return;
		}
		// Keep photos already chosen for views that exist in the new preset.
		var photos = {};
		$list.children().each( function () {
			var $c = $( this );
			photos[ $c.find( '[name$="[id]"]' ).val() ] = {
				id: $c.find( '.podstudio-photo-id' ).val(),
				url: $c.find( '.podstudio-zone__stage img' ).attr( 'src' ),
			};
		} );
		$list.empty();
		( presets[ type ] || [] ).forEach( function ( zone ) {
			var p = photos[ zone.id ];
			addCard( $.extend( {}, zone, p && p.id > 0 ? { photo_id: p.id, photo_url: p.url } : {} ) );
		} );
	} );

	$panel.on( 'click', '.podstudio-remove-zone', function () {
		$( this ).closest( '.podstudio-zone' ).remove();
	} );

	// ---- AI (merchant): cut-out of a view photo, 3D model from all view photos.
	function aiJob( body, onDone, $status, onFail ) {
		$status.text( podstudioProduct.aiWorking );
		fetch( podstudioProduct.restUrl + '/admin/ai/jobs', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': podstudioProduct.nonce },
			body: JSON.stringify( $.extend( { product: podstudioProduct.productId }, body ) ),
		} )
			.then( function ( r ) {
				return r.json().then( function ( j ) {
					if ( ! r.ok ) {
						throw new Error( j.message || r.statusText );
					}
					return j;
				} );
			} )
			.then( function poll( job ) {
				if ( job.status === 'done' ) {
					return onDone( job );
				}
				if ( job.status === 'failed' ) {
					throw new Error( job.error );
				}
				if ( job.progress ) {
					$status.text( podstudioProduct.aiWorking + ' ' + job.progress + '%' );
				}
				return new Promise( function ( res ) {
					setTimeout( res, 3000 );
				} )
					.then( function () {
						return fetch( podstudioProduct.restUrl + '/ai/jobs/' + job.id, { credentials: 'same-origin', headers: { 'X-WP-Nonce': podstudioProduct.nonce } } );
					} )
					.then( function ( r ) {
						return r.json();
					} )
					.then( poll );
			} )
			.catch( function ( e ) {
				$status.text( e.message );
				if ( onFail ) {
					onFail();
				}
			} );
	}

	$panel.on( 'click', '.podstudio-ai-model', function () {
		var $status = $panel.find( '.podstudio-ai-status' );
		var $provider = aiProvider();
		if ( ! $provider.length || $provider.data( 'configured' ) !== 1 ) {
			$status.text( podstudioProduct.aiNeedKey );
			$( '#podstudio_ai3d_key' ).trigger( 'focus' );
			return;
		}
		var $btn = $( this ).prop( 'disabled', true );
		aiJob(
			{ op: 'model3d', provider: $provider.val() },
			function ( job ) {
				setModel( job.attachment, job.url );
				$status.text( podstudioProduct.aiDone3d );
				$btn.prop( 'disabled', false );
			},
			$status,
			function () {
				$btn.prop( 'disabled', false );
			}
		);
	} );

	$panel.on( 'click', '.podstudio-ai-cutout', function () {
		var $card = $( this ).closest( '.podstudio-zone' );
		var id = parseInt( $card.find( '.podstudio-photo-id' ).val(), 10 );
		var $status = $card.find( '.podstudio-zone__ai' );
		if ( ! $status.length ) {
			$status = $( '<p class="description podstudio-zone__ai" aria-live="polite"></p>' ).appendTo( $card.find( '.podstudio-zone__photo' ) );
		}
		if ( ! id ) {
			return;
		}
		aiJob(
			{ op: 'photo_bg', attachment: id },
			function ( job ) {
				setPhoto( $card, job.attachment, job.url );
				$status.text( podstudioProduct.aiDoneCutout );
			},
			$status
		);
	} );

	// ---- Mockup sheet: one image with several views → cut out each view → assign to the print areas.
	function api( path, body ) {
		return fetch( podstudioProduct.restUrl + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': podstudioProduct.nonce },
			body: JSON.stringify( $.extend( { product: podstudioProduct.productId }, body ) ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				if ( ! r.ok ) {
					throw new Error( j.message || r.statusText );
				}
				return j;
			} );
		} );
	}

	/** The card of a view: by its 3D placement, or a new card when the product has none yet. */
	function cardFor( placement ) {
		var $found = $list.children().filter( function () {
			return $( this ).find( '[name$="[placement]"]' ).val() === placement;
		} ).first();
		if ( $found.length ) {
			return $found;
		}
		var labels = podstudioProduct.viewLabels;
		var ids = { front: 'front', back: 'back', left_sleeve: 'left_sleeve', right_sleeve: 'right_sleeve' };
		return addCard( { id: ids[ placement ], name: labels[ placement ], placement: placement, width_mm: placement.indexOf( 'sleeve' ) > -1 ? 90 : 300, height_mm: placement.indexOf( 'sleeve' ) > -1 ? 90 : 400 } );
	}

	$panel.on( 'click', '.podstudio-split-sheet', function () {
		var $status = $panel.find( '.podstudio-sheet-status' );
		var $result = $panel.find( '.podstudio-sheet-result' );
		var frame = wp.media( { title: podstudioProduct.chooseSheet, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var att = frame.state().get( 'selection' ).first().toJSON();
			$status.text( podstudioProduct.splitting );
			$result.prop( 'hidden', true ).empty();
			api( '/admin/views/split', { attachment: att.id } )
				.then( function ( res ) {
					$status.text( podstudioProduct.splitDone.replace( '%d', res.views.length ) );
					res.views.forEach( function ( v ) {
						var $sel = $( '<select>' );
						$.each( podstudioProduct.viewLabels, function ( value, label ) {
							$sel.append( $( '<option>' ).val( value ).text( label ) );
						} );
						$sel.val( v.guess );
						var $mirror = $( '<label class="podstudio-sheet-mirror"><input type="checkbox" checked> ' + $( '<span>' ).text( podstudioProduct.mirror ).html() + '</label>' );
						var $item = $( '<div class="podstudio-sheet-item">' ).data( 'view', v ).append( $( '<img>' ).attr( 'src', v.url ), $sel, $mirror );
						$mirror.toggle( v.guess.indexOf( 'sleeve' ) > -1 );
						$sel.on( 'change', function () {
							$mirror.toggle( $sel.val().indexOf( 'sleeve' ) > -1 );
						} );
						$result.append( $item );
					} );
					$result.append( $( '<button type="button" class="button button-primary podstudio-sheet-apply">' ).text( podstudioProduct.apply ) ).prop( 'hidden', false );
				} )
				.catch( function ( e ) {
					$status.text( e.message );
				} );
		} );
		frame.open();
	} );

	$panel.on( 'click', '.podstudio-sheet-apply', function () {
		var $result = $panel.find( '.podstudio-sheet-result' );
		var jobs = [];
		$result.find( '.podstudio-sheet-item' ).each( function () {
			var $item = $( this );
			var v = $item.data( 'view' );
			var placement = $item.find( 'select' ).val();
			if ( ! placement ) {
				return;
			}
			setPhoto( cardFor( placement ), v.attachment, v.url );
			if ( placement.indexOf( 'sleeve' ) > -1 && $item.find( '.podstudio-sheet-mirror input' ).prop( 'checked' ) ) {
				var opposite = placement === 'left_sleeve' ? 'right_sleeve' : 'left_sleeve';
				jobs.push(
					api( '/admin/views/mirror', { attachment: v.attachment } ).then( function ( m ) {
						setPhoto( cardFor( opposite ), m.attachment, m.url );
					} )
				);
			}
		} );
		Promise.all( jobs ).then( function () {
			$result.prop( 'hidden', true ).empty();
			$panel.find( '.podstudio-sheet-status' ).text( '' );
		} );
	} );

	// ---- 360° photo sequence.
	var spinFrame;
	function setSpin( items ) {
		$( '#podstudio_spin_ids' ).val( items.map( function ( a ) { return a.id; } ).join( ',' ) );
		setBadge( 'spin', items.length ? items.length === 1 ? podstudioProduct.photoOne : podstudioProduct.photoCount.replace( '%d', items.length ) : podstudioProduct.noPhotos, items.length >= 8 );
		var $strip = $( '#podstudio_spin_strip' ).empty();
		items.forEach( function ( a ) {
			$( '<img>', { src: a.thumb, alt: '', 'data-id': a.id, width: 48, height: 48 } ).appendTo( $strip );
		} );
	}
	function currentSpin() {
		return $( '#podstudio_spin_strip img' ).map( function () {
			return { id: $( this ).data( 'id' ), thumb: $( this ).attr( 'src' ) };
		} ).get();
	}
	$panel.on( 'click', '.podstudio-pick-spin', function () {
		if ( ! spinFrame ) {
			spinFrame = wp.media( { title: podstudioProduct.chooseSpin, library: { type: 'image' }, multiple: 'add' } );
			spinFrame.on( 'select', function () {
				var items = spinFrame.state().get( 'selection' ).toJSON().map( function ( a ) {
					var s = a.sizes || {};
					return { id: a.id, name: a.filename || a.title || '', thumb: ( s.thumbnail || s.medium || a ).url };
				} );
				// Cameras name frames in shooting order (IMG_0001, IMG_0002…): natural sort by file name.
				items.sort( function ( x, y ) {
					return x.name.localeCompare( y.name, undefined, { numeric: true } );
				} );
				setSpin( items );
			} );
		}
		spinFrame.open();
	} );
	$panel.on( 'click', '.podstudio-reverse-spin', function () {
		var items = currentSpin();
		// The first photo is the front: keep it first and reverse the turning direction.
		setSpin( items.slice( 0, 1 ).concat( items.slice( 1 ).reverse() ) );
	} );
	$panel.on( 'click', '.podstudio-clear-spin', function () {
		setSpin( [] );
	} );

	var modelFrame;
	$panel.on( 'click', '.podstudio-pick-model', function () {
		if ( ! modelFrame ) {
			modelFrame = wp.media( { title: podstudioProduct.chooseModel, library: { type: 'model/gltf-binary' }, multiple: false } );
			modelFrame.on( 'select', function () {
				var att = modelFrame.state().get( 'selection' ).first().toJSON();
				setModel( att.id, att.url );
			} );
		}
		modelFrame.open();
	} );

	$panel.on( 'click', '.podstudio-clear-model', function () {
		setModel( 0, '' );
	} );

	// ---- 3D / 360° rotation source: show what the chosen source needs.
	function setBadge( source, text, ready ) {
		$panel.find( '[data-badge="' + source + '"]' ).text( text ).toggleClass( 'is-ready', !! ready );
	}
	function setModel( id, url ) {
		$( '#podstudio_model_id' ).val( id || 0 );
		$( '#podstudio_model_url' ).val( url || '' );
		setBadge( 'model', id ? podstudioProduct.filePresent : podstudioProduct.noFile, !! id );
	}
	function showSource() {
		var source = $panel.find( 'input[name="podstudio[view_source]"]:checked' ).val() || 'auto';
		$panel.find( '.podstudio-render__choice' ).each( function () {
			$( this ).toggleClass( 'is-selected', $( this ).find( 'input' ).is( ':checked' ) );
		} );
		$panel.find( '.podstudio-render [data-for]' ).each( function () {
			var target = $( this ).data( 'for' );
			$( this ).prop( 'hidden', ! ( target === source || ( source === 'auto' && target !== 'photos' ) ) );
		} );
	}
	$panel.on( 'change', 'input[name="podstudio[view_source]"]', showSource );
	showSource();

	// ---- Optional AI provider for 3D: key saved and tested from here, no trip to the settings.
	function aiProvider() {
		return $panel.find( 'input[name="podstudio_ai3d_provider"]:checked' );
	}
	function showProvider( forceKey ) {
		var $p = aiProvider();
		var configured = $p.data( 'configured' ) === 1;
		var constant = $p.data( 'constant' ) === 1;
		$panel.find( '.podstudio-ai3d__key' ).prop( 'hidden', constant || ( configured && ! forceKey ) );
		$panel.find( '.podstudio-ai3d-change' ).prop( 'hidden', constant || ! configured || forceKey );
		$panel.find( '.podstudio-ai-model' ).toggleClass( 'is-locked', ! configured );
		var $link = $panel.find( '.podstudio-ai3d__signup' );
		$link.attr( 'href', $link.data( $p.val() ) || $link.attr( 'href' ) );
	}
	$panel.on( 'change', 'input[name="podstudio_ai3d_provider"]', function () {
		$panel.find( '.podstudio-ai-status' ).text( '' );
		showProvider( false );
	} );
	$panel.on( 'click', '.podstudio-ai3d-change', function () {
		showProvider( true );
		$( '#podstudio_ai3d_key' ).trigger( 'focus' );
	} );
	$panel.on( 'keydown', '#podstudio_ai3d_key', function ( e ) {
		// Enter would submit the whole product form.
		if ( e.key === 'Enter' ) {
			e.preventDefault();
			$panel.find( '.podstudio-ai3d-save' ).trigger( 'click' );
		}
	} );
	$panel.on( 'click', '.podstudio-ai3d-save', function () {
		var $btn = $( this ).prop( 'disabled', true );
		var $status = $panel.find( '.podstudio-ai-status' ).text( podstudioProduct.keyTesting );
		var $key = $( '#podstudio_ai3d_key' );
		fetch( podstudioProduct.restUrl + '/admin/ai/model3d', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': podstudioProduct.nonce },
			body: JSON.stringify( { provider: aiProvider().val(), key: $key.val() } ),
		} )
			.then( function ( r ) {
				return r.json().then( function ( j ) {
					if ( ! r.ok ) {
						throw new Error( j.message || r.statusText );
					}
					return j;
				} );
			} )
			.then( function ( res ) {
				$key.val( '' );
				res.providers.forEach( function ( p ) {
					var $input = $panel.find( 'input[name="podstudio_ai3d_provider"][value="' + p.id + '"]' );
					$input.data( 'configured', p.configured ? 1 : 0 );
					$input.closest( 'label' ).find( '.podstudio-ai3d__state' ).text( p.configured ? podstudioProduct.keySaved : podstudioProduct.noKey ).toggleClass( 'is-ready', p.configured );
				} );
				showProvider( false );
				$status.text( res.message );
			} )
			.catch( function ( e ) {
				$status.text( e.message );
			} )
			.then( function () {
				$btn.prop( 'disabled', false );
			} );
	} );
	showProvider( false );
} )( jQuery );
