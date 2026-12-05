/**
 * 5pixel COD for WooCommerce – rules editor.
 *
 * Rules are kept in a JS array and written as JSON into a hidden textarea,
 * which the settings form saves. The PHP side sanitises everything again.
 */
( function ( $ ) {
	'use strict';

	var data = window.wdobAdmin || {};
	var __ = window.wp && wp.i18n ? wp.i18n.__ : function ( s ) { return s; };
	var sprintf = window.wp && wp.i18n ? wp.i18n.sprintf : function ( s ) { return s; };
	var D = '5pixel-cod-for-woocommerce';
	var uid = 0;

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			if ( key === 'text' ) {
				node.textContent = attrs[ key ];
			} else if ( key === 'className' ) {
				node.className = attrs[ key ];
			} else if ( key.indexOf( 'on' ) === 0 && typeof attrs[ key ] === 'function' ) {
				node.addEventListener( key.slice( 2 ), attrs[ key ] );
			} else if ( attrs[ key ] === true ) {
				node.setAttribute( key, key );
			} else if ( attrs[ key ] !== false && attrs[ key ] !== null && attrs[ key ] !== undefined ) {
				node.setAttribute( key, attrs[ key ] );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function nextId( prefix ) {
		uid += 1;
		return 'wdob-' + prefix + '-' + uid;
	}

	function newRuleId() {
		return 'r' + Math.random().toString( 36 ).slice( 2, 10 );
	}

	function field( label, control, help ) {
		var id = control.id || nextId( 'f' );
		control.id = id;
		return el( 'div', { className: 'wdob-f' }, [
			el( 'label', { 'for': id, className: 'wdob-f__label', text: label } ),
			control,
			help ? el( 'span', { className: 'px5-help', text: help } ) : null
		] );
	}

	function options( select, list, selected, multiple ) {
		Object.keys( list || {} ).forEach( function ( value ) {
			var opt = el( 'option', { value: value, text: list[ value ] } );
			if ( multiple ? selected.indexOf( value ) !== -1 : selected === value ) {
				opt.selected = true;
			}
			select.appendChild( opt );
		} );
	}

	function enhance( select, ajax ) {
		if ( ! $.fn.selectWoo ) {
			return;
		}
		var args = { width: '100%', dropdownAutoWidth: false, closeOnSelect: ! select.multiple };
		if ( ajax ) {
			args.minimumInputLength = 2;
			args.ajax = {
				url: data.ajax,
				dataType: 'json',
				delay: 250,
				data: function ( params ) {
					return {
						term: params.term,
						action: ajax === 'products' ? 'woocommerce_json_search_products_and_variations' : 'woocommerce_json_search_customers',
						security: data.nonces[ ajax ]
					};
				},
				processResults: function ( res ) {
					var out = [];
					$.each( res || {}, function ( id, text ) {
						out.push( { id: String( id ), text: text } );
					} );
					return { results: out };
				},
				cache: true
			};
		}
		$( select ).selectWoo( args ).on( 'change', function () {
			select.dispatchEvent( new Event( 'wdob-change', { bubbles: true } ) );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Condition                                                          */
	/* ------------------------------------------------------------------ */

	function typeSelect( cond ) {
		var select = el( 'select', { className: 'px5-input wdob-c__type', 'aria-label': __( 'Condition', D ) } );
		var groups = {};
		Object.keys( data.types ).forEach( function ( key ) {
			var t = data.types[ key ];
			if ( ! groups[ t.group ] ) {
				groups[ t.group ] = el( 'optgroup', { label: t.group } );
				select.appendChild( groups[ t.group ] );
			}
			var opt = el( 'option', { value: key, text: t.label } );
			if ( key === cond.type ) {
				opt.selected = true;
			}
			groups[ t.group ].appendChild( opt );
		} );
		return select;
	}

	function defaultCond( type ) {
		var t = data.types[ type ];
		var c = { type: type, op: t.ops[ 0 ], values: [], text: '', min: '', max: '', base: '' };
		if ( t.input === 'choice' ) {
			c.values = [ Object.keys( t.choices )[ 0 ] ];
		}
		if ( t.bases ) {
			c.base = Object.keys( t.bases )[ 0 ];
		}
		return c;
	}

	function valueControl( cond, t, onChange ) {
		var wrap = el( 'div', { className: 'wdob-c__value' } );
		var list;

		if ( t.input === 'select' || t.input === 'products' || t.input === 'users' ) {
			var select = el( 'select', { multiple: true, className: 'px5-input', 'aria-label': t.label } );
			if ( t.input === 'select' ) {
				list = t.choices || data.sources[ t.source ] || {};
				options( select, list, ( cond.values || [] ).map( String ), true );
			} else {
				( cond.values || [] ).forEach( function ( id ) {
					var label = ( data.labels[ t.input ] || {} )[ id ] || ( '#' + id );
					select.appendChild( el( 'option', { value: id, text: label, selected: true } ) );
				} );
			}
			select.addEventListener( 'change', function () {
				cond.values = Array.prototype.filter.call( select.options, function ( o ) { return o.selected; } ).map( function ( o ) { return o.value; } );
				onChange();
			} );
			select.addEventListener( 'wdob-change', function () {
				cond.values = ( $( select ).val() || [] ).map( String );
				onChange();
			} );
			wrap.appendChild( select );
			setTimeout( function () { enhance( select, t.input === 'select' ? null : t.input ); }, 0 );
		} else if ( t.input === 'lines' ) {
			var area = el( 'textarea', { className: 'px5-input px5-mono', rows: 3, 'aria-label': t.label } );
			area.value = cond.text || '';
			area.addEventListener( 'input', function () {
				cond.text = area.value;
				onChange();
			} );
			wrap.appendChild( area );
		} else if ( t.input === 'choice' ) {
			var choice = el( 'select', { className: 'px5-input', 'aria-label': t.label } );
			options( choice, t.choices, ( cond.values || [] )[ 0 ] || '', false );
			choice.addEventListener( 'change', function () {
				cond.values = [ choice.value ];
				onChange();
			} );
			wrap.appendChild( choice );
		} else if ( t.input === 'range' || t.input === 'time' || t.input === 'date' ) {
			var type = t.input === 'range' ? 'text' : t.input;
			var min = el( 'input', { type: type, className: 'px5-input px5-input--short', placeholder: type === 'text' ? __( 'from', D ) : '', 'aria-label': __( 'From', D ), inputmode: type === 'text' ? 'decimal' : null } );
			var max = el( 'input', { type: type, className: 'px5-input px5-input--short', placeholder: type === 'text' ? __( 'to', D ) : '', 'aria-label': __( 'To', D ), inputmode: type === 'text' ? 'decimal' : null } );
			min.value = cond.min || '';
			max.value = cond.max || '';
			min.addEventListener( 'input', function () { cond.min = min.value; onChange(); } );
			max.addEventListener( 'input', function () { cond.max = max.value; onChange(); } );
			var row = el( 'div', { className: 'wdob-range' }, [ min, el( 'span', { text: '–' } ), max, t.unit ? el( 'span', { className: 'px5-help', text: t.unit } ) : null ] );
			wrap.appendChild( row );
			if ( t.bases ) {
				var base = el( 'select', { className: 'px5-input', 'aria-label': __( 'Amount', D ) } );
				options( base, t.bases, cond.base || Object.keys( t.bases )[ 0 ], false );
				base.addEventListener( 'change', function () { cond.base = base.value; onChange(); } );
				wrap.appendChild( base );
			}
		}
		if ( t.help ) {
			wrap.appendChild( el( 'span', { className: 'px5-help', text: t.help } ) );
		}
		return wrap;
	}

	function renderCond( rule, index, onChange, rerender ) {
		var cond = rule.conds[ index ];
		var t = data.types[ cond.type ];
		if ( ! t ) {
			return el( 'div', { className: 'wdob-c wdob-c--unknown' }, [
				el( 'span', { text: sprintf( __( 'Condition "%s" needs a plugin that is not active.', D ), cond.type ) } ),
				el( 'button', { type: 'button', className: 'wdob-icon', text: '×', 'aria-label': __( 'Remove condition', D ), onclick: function () { rule.conds.splice( index, 1 ); rerender(); } } )
			] );
		}
		var type = typeSelect( cond );
		type.addEventListener( 'change', function () {
			rule.conds[ index ] = defaultCond( type.value );
			rerender();
		} );
		var op = el( 'select', { className: 'px5-input wdob-c__op', 'aria-label': __( 'Operator', D ) } );
		t.ops.forEach( function ( key ) {
			var opt = el( 'option', { value: key, text: data.operators[ key ] || key } );
			if ( key === cond.op ) {
				opt.selected = true;
			}
			op.appendChild( opt );
		} );
		op.addEventListener( 'change', function () { cond.op = op.value; onChange(); } );
		if ( t.ops.length === 1 ) {
			op.hidden = true;
		}
		return el( 'div', { className: 'wdob-c' }, [
			el( 'div', { className: 'wdob-c__head' }, [ type, op ] ),
			valueControl( cond, t, onChange ),
			el( 'button', { type: 'button', className: 'wdob-icon wdob-c__remove', text: '×', title: __( 'Remove condition', D ), 'aria-label': __( 'Remove condition', D ), onclick: function () { rule.conds.splice( index, 1 ); rerender(); } } )
		] );
	}

	/* ------------------------------------------------------------------ */
	/* Rule                                                               */
	/* ------------------------------------------------------------------ */

	function input( value, attrs, onInput ) {
		var node = el( 'input', $.extend( { type: 'text', className: 'px5-input' }, attrs ) );
		node.value = value === undefined || value === null ? '' : value;
		node.addEventListener( 'input', function () { onInput( node.value ); } );
		return node;
	}

	function select( list, value, onSelect ) {
		var node = el( 'select', { className: 'px5-input' } );
		options( node, list, value, false );
		node.addEventListener( 'change', function () { onSelect( node.value ); } );
		return node;
	}

	function kindFields( kind, rule, onChange ) {
		var box = el( 'div', { className: 'wdob-rule__fields' } );
		if ( kind === 'restrict' ) {
			box.appendChild( field( __( 'Message for the customer', D ), input( rule.message, { placeholder: __( 'Empty = general reason', D ) }, function ( v ) { rule.message = v; onChange(); } ), __( 'Shown when "show the reason" is on (General tab).', D ) ) );
		}
		if ( kind === 'fee' ) {
			var types = { fixed: __( 'Fixed amount', D ), percent: __( 'Percentage', D ), both: __( 'Fixed + percentage', D ) };
			var bases = { subtotal: __( 'products after discounts, without tax', D ), subtotal_tax: __( 'products with tax', D ), subtotal_shipping: __( 'products and shipping, without tax', D ), subtotal_tax_shipping: __( 'products and shipping with tax', D ) };
			var grid = el( 'div', { className: 'wdob-grid' } );
			var amountField, percentField, baseField;
			var priceLabel = function ( key ) { return key; }; // labels() below writes the final text
			grid.appendChild( field( __( 'Fee type', D ), select( types, rule.type || 'fixed', function ( v ) { rule.type = v; toggle(); onChange(); } ) ) );
			amountField = field( priceLabel( 'amount' ), input( rule.amount, { inputmode: 'decimal', className: 'px5-input px5-input--short' }, function ( v ) { rule.amount = v; onChange(); } ) );
			percentField = field( __( 'Percentage (%)', D ), input( rule.percent, { inputmode: 'decimal', className: 'px5-input px5-input--short' }, function ( v ) { rule.percent = v; onChange(); } ) );
			baseField = field( __( 'Percentage of', D ), select( bases, rule.base || 'subtotal', function ( v ) { rule.base = v; onChange(); } ) );
			grid.appendChild( amountField );
			grid.appendChild( percentField );
			grid.appendChild( baseField );
			grid.appendChild( field( priceLabel( 'min' ), input( rule.min, { inputmode: 'decimal', className: 'px5-input px5-input--short' }, function ( v ) { rule.min = v; onChange(); } ) ) );
			grid.appendChild( field( priceLabel( 'max' ), input( rule.max, { inputmode: 'decimal', className: 'px5-input px5-input--short' }, function ( v ) { rule.max = v; onChange(); } ) ) );
			box.appendChild( grid );

			var units = { '': __( 'nothing', D ), weight: sprintf( __( 'for every started %s', D ), data.weightUnit || 'kg' ), qty: __( 'for every item', D ) };
			var unitGrid = el( 'div', { className: 'wdob-grid' } );
			var unitAmountField, unitFromField;
			unitGrid.appendChild( field( __( 'Add extra', D ), select( units, rule.unit || '', function ( v ) { rule.unit = v; toggle(); onChange(); } ) ) );
			unitAmountField = field( priceLabel( 'unit' ), input( rule.unit_amount, { inputmode: 'decimal', className: 'px5-input px5-input--short' }, function ( v ) { rule.unit_amount = v; onChange(); } ) );
			unitFromField = field( __( 'Count only over', D ), input( rule.unit_from, { inputmode: 'decimal', className: 'px5-input px5-input--short', placeholder: '0' }, function ( v ) { rule.unit_from = v; onChange(); } ), __( 'E.g. 5 = extra amount only for the weight or items over 5.', D ) );
			unitGrid.appendChild( unitAmountField );
			unitGrid.appendChild( unitFromField );
			box.appendChild( unitGrid );

			var others = ( data.currencies || [] ).filter( function ( c ) { return c !== data.base; } );
			if ( others.length ) {
				rule.amounts = rule.amounts && ! Array.isArray( rule.amounts ) ? rule.amounts : {};
				var cur = el( 'div', { className: 'wdob-grid' } );
				others.forEach( function ( code ) {
					cur.appendChild( field( priceLabel( 'cur:' + code ), input( rule.amounts[ code ], { inputmode: 'decimal', className: 'px5-input px5-input--short', placeholder: __( 'converted', D ) }, function ( v ) { rule.amounts[ code ] = v; onChange(); } ) ) );
				} );
				box.appendChild( el( 'p', { className: 'px5-help', text: __( 'Fixed amount in other currencies. Empty = converted from the store currency.', D ) } ) );
				box.appendChild( cur );
			}

			var grid2 = el( 'div', { className: 'wdob-grid' } );
			grid2.appendChild( field( __( 'Name in the order', D ), input( rule.label, { placeholder: __( 'Cash on delivery fee', D ) }, function ( v ) { rule.label = v; onChange(); } ) ) );
			var taxable = el( 'input', { type: 'checkbox' } );
			taxable.checked = !! Number( rule.taxable );
			taxable.addEventListener( 'change', function () { rule.taxable = taxable.checked ? 1 : 0; labels(); onChange(); } );
			grid2.appendChild( field( __( 'Taxable', D ), el( 'span', { className: 'px5-toggle' }, [ taxable, el( 'span', { className: 'px5-toggle__track', 'aria-hidden': 'true' } ) ] ) ) );
			grid2.appendChild( field( __( 'Tax class', D ), select( data.taxClasses, rule.tax_class || '', function ( v ) { rule.tax_class = v; onChange(); } ) ) );
			box.appendChild( grid2 );

			// Every amount says whether it is entered with or without tax (General tab → Entered fees are).
			var labels = function () {
				var note = ! data.tax.on || ! Number( rule.taxable ) ? data.tax.none : ( data.tax.incl ? data.tax.with : data.tax.without );
				box.querySelectorAll( 'label[data-price]' ).forEach( function ( label ) {
					var key = label.getAttribute( 'data-price' );
					var cur = key.indexOf( 'cur:' ) === 0 ? key.slice( 4 ) : data.base;
					var names = { amount: __( 'Amount', D ), min: __( 'Minimum fee', D ), max: __( 'Maximum fee', D ), unit: __( 'Extra amount', D ) };
					var name = names[ key ] || sprintf( __( 'Amount in %s', D ), cur );
					/* translators: 1: field name, 2: currency, 3: with tax / without tax */
					label.textContent = sprintf( __( '%1$s (%2$s, %3$s)', D ), name, cur, note );
				} );
			};
			box.querySelectorAll( 'label.wdob-f__label' ).forEach( function ( label ) {
				if ( [ 'amount', 'min', 'max', 'unit' ].indexOf( label.textContent ) !== -1 || label.textContent.indexOf( 'cur:' ) === 0 ) {
					label.setAttribute( 'data-price', label.textContent );
				}
			} );
			labels();
			box.appendChild( el( 'p', { className: 'px5-help', text: data.tax.hint } ) );

			var toggle = function () {
				var type = rule.type || 'fixed';
				amountField.hidden = type === 'percent';
				percentField.hidden = type === 'fixed';
				baseField.hidden = type === 'fixed';
				unitAmountField.hidden = ! rule.unit;
				unitFromField.hidden = ! rule.unit;
			};
			toggle();
		}
		return box;
	}

	function newRule( kind ) {
		var rule = { id: newRuleId(), name: '', on: 1, conds: [] };
		if ( kind === 'fee' ) {
			$.extend( rule, { type: 'fixed', amount: '', percent: '', base: 'subtotal', min: '', max: '', label: '', taxable: 1, tax_class: '', amounts: {}, unit: '', unit_amount: '', unit_from: '' } );
		}
		if ( kind === 'restrict' ) {
			rule.message = '';
		}
		return rule;
	}

	function Editor( root ) {
		this.root = root;
		this.kind = root.getAttribute( 'data-kind' );
		this.store = root.querySelector( '.wdob-rules__data' );
		this.list = root.querySelector( '.wdob-rules__list' );
		this.empty = root.querySelector( '.wdob-rules__empty' );
		try {
			this.rules = JSON.parse( this.store.value || '[]' ) || [];
		} catch ( e ) {
			this.rules = ( data.rules || {} )[ this.kind ] || [];
		}
		var self = this;
		root.querySelector( '.wdob-rules__add' ).addEventListener( 'click', function () {
			self.rules.push( newRule( self.kind ) );
			self.render( self.rules.length - 1 );
		} );
		this.render();
	}

	Editor.prototype.sync = function () {
		this.store.value = JSON.stringify( this.rules );
	};

	Editor.prototype.render = function ( focusIndex ) {
		var self = this;
		this.list.innerHTML = '';
		this.empty.hidden = this.rules.length > 0;
		this.rules.forEach( function ( rule, i ) {
			self.list.appendChild( self.renderRule( rule, i ) );
		} );
		this.sync();
		if ( typeof focusIndex === 'number' ) {
			var name = this.list.querySelectorAll( '.wdob-rule__name' )[ focusIndex ];
			if ( name ) {
				name.focus();
			}
		}
	};

	Editor.prototype.renderRule = function ( rule, i ) {
		var self = this;
		var onChange = function () { self.sync(); };
		var rerender = function () { self.render(); };
		rule.conds = rule.conds || [];

		var on = el( 'input', { type: 'checkbox', 'aria-label': __( 'Rule is active', D ) } );
		on.checked = !! Number( rule.on );
		on.addEventListener( 'change', function () { rule.on = on.checked ? 1 : 0; card.classList.toggle( 'is-off', ! on.checked ); onChange(); } );

		var name = input( rule.name, { className: 'px5-input wdob-rule__name', placeholder: sprintf( __( 'Rule %d', D ), i + 1 ), 'aria-label': __( 'Rule name', D ) }, function ( v ) { rule.name = v; onChange(); } );

		var move = function ( dir ) {
			var j = i + dir;
			if ( j < 0 || j >= self.rules.length ) {
				return;
			}
			var tmp = self.rules[ i ];
			self.rules[ i ] = self.rules[ j ];
			self.rules[ j ] = tmp;
			self.render();
		};

		var head = el( 'div', { className: 'wdob-rule__head' }, [
			el( 'span', { className: 'wdob-rule__num px5-mono', text: String( i + 1 ) } ),
			el( 'span', { className: 'px5-toggle' }, [ on, el( 'span', { className: 'px5-toggle__track', 'aria-hidden': 'true' } ) ] ),
			name,
			el( 'span', { className: 'wdob-rule__tools' }, [
				el( 'button', { type: 'button', className: 'wdob-icon', text: '↑', title: __( 'Move up', D ), 'aria-label': __( 'Move up', D ), disabled: i === 0, onclick: function () { move( -1 ); } } ),
				el( 'button', { type: 'button', className: 'wdob-icon', text: '↓', title: __( 'Move down', D ), 'aria-label': __( 'Move down', D ), disabled: i === self.rules.length - 1, onclick: function () { move( 1 ); } } ),
				el( 'button', { type: 'button', className: 'wdob-icon', text: '⧉', title: __( 'Duplicate', D ), 'aria-label': __( 'Duplicate', D ), onclick: function () {
					var copy = JSON.parse( JSON.stringify( rule ) );
					copy.id = newRuleId();
					copy.name = copy.name ? sprintf( __( '%s (copy)', D ), copy.name ) : '';
					self.rules.splice( i + 1, 0, copy );
					self.render( i + 1 );
				} } ),
				el( 'button', { type: 'button', className: 'wdob-icon wdob-icon--danger', text: '×', title: __( 'Delete rule', D ), 'aria-label': __( 'Delete rule', D ), onclick: function () {
					if ( window.confirm( __( 'Delete this rule?', D ) ) ) {
						self.rules.splice( i, 1 );
						self.render();
					}
				} } )
			] )
		] );

		var conds = el( 'div', { className: 'wdob-rule__conds' } );
		if ( ! rule.conds.length ) {
			conds.appendChild( el( 'p', { className: 'px5-help', text: __( 'No conditions – the rule applies to every order.', D ) } ) );
		}
		rule.conds.forEach( function ( c, ci ) {
			if ( ci > 0 ) {
				conds.appendChild( el( 'div', { className: 'wdob-and', text: __( 'and', D ) } ) );
			}
			conds.appendChild( renderCond( rule, ci, onChange, rerender ) );
		} );
		var add = el( 'button', { type: 'button', className: 'px5-btn px5-btn--secondary wdob-add-cond', text: __( 'Add condition', D ), onclick: function () {
			rule.conds.push( defaultCond( 'country' ) );
			rerender();
		} } );

		var card = el( 'div', { className: 'wdob-rule' + ( Number( rule.on ) ? '' : ' is-off' ) }, [
			head,
			el( 'div', { className: 'wdob-rule__body' }, [
				el( 'h3', { className: 'wdob-rule__sub', text: __( 'Conditions', D ) } ),
				conds,
				el( 'p', {}, [ add ] ),
				this.kind === 'verify' ? null : el( 'h3', { className: 'wdob-rule__sub', text: this.kind === 'restrict' ? __( 'Then hide cash on delivery', D ) : __( 'Then', D ) } ),
				this.kind === 'verify' ? null : kindFields( this.kind, rule, onChange )
			] )
		] );
		return card;
	};

	$( function () {
		document.querySelectorAll( '.wdob-rules' ).forEach( function ( root ) {
			var editor = new Editor( root );
			var form = root.closest( 'form' );
			if ( form ) {
				form.addEventListener( 'submit', function () { editor.sync(); } );
			}
		} );
		document.querySelectorAll( 'select.wdob-multi' ).forEach( function ( s ) { enhance( s ); } );
	} );
}( jQuery ) );
