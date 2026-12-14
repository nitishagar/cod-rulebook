<?php
/**
 * Rule engine — pure evaluation of hide rules + fee (I1, I11–I13).
 *
 * `codrb_evaluate()` is a pure function of plain PHP arrays: no WordPress or
 * WooCommerce calls inside, so it unit-tests without stubs. Every rule type
 * degrades to "no match" on missing input (never a wrong hide).
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Evaluate hide rules and the fee for one snapshot.
 *
 * @param array $snapshot Snapshot shape from codrb_default_snapshot().
 * @param array $settings Settings shape from codrb_default_settings().
 * @return array{hide: bool, matched: array, fee: ?array, notes: array}
 */
function codrb_evaluate( $snapshot, $settings ) {
	$snapshot = array_merge( codrb_default_snapshot(), is_array( $snapshot ) ? $snapshot : array() );
	$settings = array_merge( codrb_default_settings(), is_array( $settings ) ? $settings : array() );

	$rules   = is_array( $settings['codrb_rules'] ) ? $settings['codrb_rules'] : array();
	$matched = array();
	foreach ( $rules as $rule ) {
		if ( ! is_array( $rule ) ) {
			continue;
		}
		if ( codrb_rule_matches( $rule, $snapshot ) ) {
			$matched[] = isset( $rule['id'] ) ? $rule['id'] : '';
		}
	}

	$hide = false;
	if ( ! empty( $rules ) ) {
		if ( 'AND' === $settings['codrb_rules_operator'] ) {
			$hide = count( $matched ) === count( $rules );
		} else {
			$hide = ! empty( $matched );
		}
	}

	$fee = null;
	if ( ! $hide && 'yes' === $settings['codrb_fee_enabled'] && ! empty( $snapshot['cod_chosen'] ) ) {
		$fee = codrb_build_fee( $snapshot, $settings );
	}

	return array(
		'hide'    => $hide,
		'matched' => $matched,
		'fee'     => $fee,
		'notes'   => codrb_note_parts( $rules, $matched, $fee ),
	);
}

/**
 * Build the fee line (or null when no line applies).
 *
 * @param array $snapshot Snapshot.
 * @param array $settings Settings.
 * @return ?array{amount: float, label: string, taxable: bool, tax_class: string}
 */
function codrb_build_fee( $snapshot, $settings ) {
	$fixed   = $settings['codrb_fee_fixed'];
	$percent = $settings['codrb_fee_percent'];
	$zone_id = $snapshot['shipping_zone_id'];
	if ( null !== $zone_id && '' !== $zone_id && isset( $settings['codrb_fee_zones'][ $zone_id ] ) && is_array( $settings['codrb_fee_zones'][ $zone_id ] ) ) {
		$override = $settings['codrb_fee_zones'][ $zone_id ];
		if ( isset( $override['fixed'] ) && '' !== $override['fixed'] ) {
			$fixed = $override['fixed'];
		}
		if ( isset( $override['percent'] ) && '' !== $override['percent'] ) {
			$percent = $override['percent'];
		}
	}
	$amount = codrb_fee_amount(
		$fixed,
		$percent,
		(float) $snapshot['prefee_total'],
		$settings['codrb_fee_min'],
		$settings['codrb_fee_max'],
		(int) $snapshot['currency_decimals']
	);
	if ( $amount <= 0 ) {
		return null;
	}
	return array(
		'amount'    => $amount,
		'label'     => (string) $settings['codrb_fee_label'],
		'taxable'   => 'yes' === $settings['codrb_fee_taxable'],
		'tax_class' => (string) $settings['codrb_fee_tax_class'],
	);
}

/**
 * Dispatch one rule to its type evaluator. Unknown types never match.
 *
 * @param array $rule     Rule array.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_rule_matches( $rule, $snapshot ) {
	$type = isset( $rule['type'] ) ? $rule['type'] : '';
	switch ( $type ) {
		case 'cart_total':
			return codrb_match_cart_total( $rule, $snapshot );
		case 'products':
			return codrb_match_ids_in_lines( $rule, $snapshot, 'product' );
		case 'categories':
			return codrb_match_ids_in_lines( $rule, $snapshot, 'category' );
		case 'shipping_zone':
			return codrb_match_shipping_zone( $rule, $snapshot );
		case 'shipping_method':
			return codrb_match_shipping_method( $rule, $snapshot );
		case 'postcode':
			return codrb_match_postcode_rule( $rule, $snapshot );
		case 'country':
		case 'state':
		case 'city':
			return codrb_match_address_token( $rule, $snapshot, $type );
		case 'user_role':
			return codrb_match_user_role( $rule, $snapshot );
		case 'customer_type':
			return codrb_match_customer_type( $rule, $snapshot );
		case 'virtual':
			return codrb_match_virtual( $rule, $snapshot );
		default:
			return false;
	}
}

/**
 * Cart total rule: hide when the pre-fee total is above/below the amount.
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_cart_total( $rule, $snapshot ) {
	if ( ! isset( $rule['amount'] ) || ! is_numeric( $rule['amount'] ) ) {
		return false;
	}
	$total     = (float) $snapshot['prefee_total'];
	$amount    = (float) $rule['amount'];
	$condition = isset( $rule['condition'] ) ? $rule['condition'] : '';
	if ( 'above' === $condition ) {
		return $total > $amount;
	}
	if ( 'below' === $condition ) {
		return $total < $amount;
	}
	return false;
}

/**
 * Collect product or category IDs present in cart lines.
 *
 * @param array  $snapshot Snapshot.
 * @param string $kind     'product' or 'category'.
 * @return array
 */
function codrb_line_ids( $snapshot, $kind ) {
	$ids = array();
	if ( ! is_array( $snapshot['lines'] ) ) {
		return $ids;
	}
	foreach ( $snapshot['lines'] as $line ) {
		if ( ! is_array( $line ) ) {
			continue;
		}
		if ( 'product' === $kind ) {
			if ( isset( $line['product_id'] ) ) {
				$ids[] = (int) $line['product_id'];
			}
			if ( isset( $line['variation_id'] ) && (int) $line['variation_id'] > 0 ) {
				$ids[] = (int) $line['variation_id'];
			}
		} elseif ( isset( $line['category_ids'] ) && is_array( $line['category_ids'] ) ) {
			foreach ( $line['category_ids'] as $cat ) {
				$ids[] = (int) $cat;
			}
		}
	}
	return $ids;
}

/**
 * Products/categories rule.
 *
 * @param array  $rule Rule.
 * @param array  $snapshot Snapshot.
 * @param string $kind 'product' or 'category'.
 * @return bool
 */
function codrb_match_ids_in_lines( $rule, $snapshot, $kind ) {
	$ids = isset( $rule['ids'] ) && is_array( $rule['ids'] ) ? array_map( 'intval', $rule['ids'] ) : array();
	if ( empty( $ids ) ) {
		return false;
	}
	$present = codrb_line_ids( $snapshot, $kind );
	$any     = count( array_intersect( $ids, $present ) ) > 0;
	$mode    = isset( $rule['mode'] ) ? $rule['mode'] : '';
	if ( 'any_present' === $mode ) {
		return $any;
	}
	if ( 'none_present' === $mode ) {
		return ! $any && ! empty( $present );
	}
	return false;
}

/**
 * Shipping zone rule. Unknown zone never matches (degrade open).
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_shipping_zone( $rule, $snapshot ) {
	$zone_ids = isset( $rule['zone_ids'] ) && is_array( $rule['zone_ids'] ) ? array_map( 'strval', $rule['zone_ids'] ) : array();
	if ( empty( $zone_ids ) ) {
		return false;
	}
	$zone_id = $snapshot['shipping_zone_id'];
	if ( null === $zone_id || '' === $zone_id ) {
		return false;
	}
	$in   = in_array( (string) $zone_id, $zone_ids, true );
	$mode = isset( $rule['mode'] ) ? $rule['mode'] : '';
	if ( 'in' === $mode ) {
		return $in;
	}
	if ( 'not_in' === $mode ) {
		return ! $in;
	}
	return false;
}

/**
 * Shipping method rule. Listed IDs match full instance IDs ("flat_rate:3")
 * or bare method IDs ("flat_rate"). No chosen method never matches.
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_shipping_method( $rule, $snapshot ) {
	$listed = isset( $rule['method_ids'] ) && is_array( $rule['method_ids'] ) ? array_map( 'strval', $rule['method_ids'] ) : array();
	if ( empty( $listed ) ) {
		return false;
	}
	$chosen = isset( $snapshot['shipping_method_ids'] ) && is_array( $snapshot['shipping_method_ids'] ) ? $snapshot['shipping_method_ids'] : array();
	if ( empty( $chosen ) ) {
		return false;
	}
	$any = false;
	foreach ( $chosen as $id ) {
		$id     = (string) $id;
		$method = $id;
		$pos    = strpos( $id, ':' );
		if ( false !== $pos ) {
			$method = substr( $id, 0, $pos );
		}
		if ( in_array( $id, $listed, true ) || in_array( $method, $listed, true ) ) {
			$any = true;
			break;
		}
	}
	$mode = isset( $rule['mode'] ) ? $rule['mode'] : '';
	if ( 'in' === $mode ) {
		return $any;
	}
	if ( 'not_in' === $mode ) {
		return ! $any;
	}
	return false;
}

/**
 * Postcode rule over lists, ranges, and wildcards. Missing postcode never matches.
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_postcode_rule( $rule, $snapshot ) {
	$patterns = isset( $rule['patterns'] ) && is_array( $rule['patterns'] ) ? $rule['patterns'] : array();
	if ( empty( $patterns ) ) {
		return false;
	}
	$postcode = isset( $snapshot['postcode'] ) ? (string) $snapshot['postcode'] : '';
	if ( '' === trim( $postcode ) ) {
		return false;
	}
	$in   = codrb_match_postcode( $patterns, $postcode );
	$mode = isset( $rule['mode'] ) ? $rule['mode'] : '';
	if ( 'in' === $mode ) {
		return $in;
	}
	if ( 'not_in' === $mode ) {
		return ! $in;
	}
	return false;
}

/**
 * Country/state/city exact-token rule. Missing value never matches.
 *
 * @param array  $rule Rule.
 * @param array  $snapshot Snapshot.
 * @param string $field Snapshot field name.
 * @return bool
 */
function codrb_match_address_token( $rule, $snapshot, $field ) {
	$values = isset( $rule['values'] ) && is_array( $rule['values'] ) ? $rule['values'] : array();
	if ( empty( $values ) ) {
		return false;
	}
	$value = isset( $snapshot[ $field ] ) ? (string) $snapshot[ $field ] : '';
	if ( '' === trim( $value ) ) {
		return false;
	}
	$norm = codrb_normalize_token( $value );
	$in   = false;
	foreach ( $values as $candidate ) {
		if ( codrb_normalize_token( $candidate ) === $norm ) {
			$in = true;
			break;
		}
	}
	$mode = isset( $rule['mode'] ) ? $rule['mode'] : '';
	if ( 'in' === $mode ) {
		return $in;
	}
	if ( 'not_in' === $mode ) {
		return ! $in;
	}
	return false;
}

/**
 * User role rule.
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_user_role( $rule, $snapshot ) {
	$logged_in = ! empty( $snapshot['is_logged_in'] );
	$mode      = isset( $rule['mode'] ) ? $rule['mode'] : '';
	if ( 'guest' === $mode ) {
		return ! $logged_in;
	}
	if ( 'logged_in' === $mode ) {
		return $logged_in;
	}
	if ( ! $logged_in ) {
		return false;
	}
	$roles = isset( $rule['roles'] ) && is_array( $rule['roles'] ) ? $rule['roles'] : array();
	if ( empty( $roles ) ) {
		return false;
	}
	$user_roles = isset( $snapshot['roles'] ) && is_array( $snapshot['roles'] ) ? $snapshot['roles'] : array();
	$any        = count( array_intersect( $roles, $user_roles ) ) > 0;
	if ( 'in' === $mode ) {
		return $any;
	}
	if ( 'not_in' === $mode ) {
		return ! $any;
	}
	return false;
}

/**
 * Customer type rule: first order, returning, or guest.
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_customer_type( $rule, $snapshot ) {
	$kind      = isset( $rule['kind'] ) ? $rule['kind'] : '';
	$logged_in = ! empty( $snapshot['is_logged_in'] );
	if ( 'guest' === $kind ) {
		return ! $logged_in;
	}
	if ( ! empty( $snapshot['history_unknown'] ) ) {
		return false;
	}
	$count = $logged_in ? (int) $snapshot['order_count'] : (int) $snapshot['guest_order_count'];
	if ( 'first_order' === $kind ) {
		return 0 === $count;
	}
	if ( 'returning' === $kind ) {
		return $count > 0;
	}
	return false;
}

/**
 * Virtual/downloadable rule.
 *
 * @param array $rule Rule.
 * @param array $snapshot Snapshot.
 * @return bool
 */
function codrb_match_virtual( $rule, $snapshot ) {
	$lines = isset( $snapshot['lines'] ) && is_array( $snapshot['lines'] ) ? $snapshot['lines'] : array();
	if ( empty( $lines ) ) {
		return false;
	}
	$scope = isset( $rule['scope'] ) ? $rule['scope'] : '';
	$flags = array();
	foreach ( $lines as $line ) {
		if ( ! is_array( $line ) ) {
			continue;
		}
		$flags[] = ! empty( $line['virtual'] ) || ! empty( $line['downloadable'] );
	}
	if ( empty( $flags ) ) {
		return false;
	}
	if ( 'contains' === $scope ) {
		return in_array( true, $flags, true );
	}
	if ( 'only' === $scope ) {
		return ! in_array( false, $flags, true );
	}
	return false;
}

/**
 * Human-readable note parts for matched rules + fee (order-note content).
 *
 * @param array      $rules   All rules.
 * @param array      $matched Matched rule IDs.
 * @param array|null $fee     Fee array or null.
 * @return array
 */
function codrb_note_parts( $rules, $matched, $fee ) {
	$parts = array();
	$by_id = array();
	foreach ( $rules as $rule ) {
		if ( is_array( $rule ) && isset( $rule['id'] ) ) {
			$by_id[ $rule['id'] ] = $rule;
		}
	}
	foreach ( $matched as $id ) {
		$message = isset( $by_id[ $id ]['message'] ) && '' !== $by_id[ $id ]['message']
			? (string) $by_id[ $id ]['message']
			: sprintf( 'Rule %s matched.', $id );
		$parts[] = $message;
	}
	if ( null !== $fee ) {
		$parts[] = sprintf( 'COD fee applied: %s %s.', $fee['label'], (string) $fee['amount'] );
	}
	return $parts;
}
