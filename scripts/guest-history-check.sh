#!/usr/bin/env bash
# Verify guest order-history lookup against real Woo in the current HPOS mode.
set -euo pipefail
cd "$(dirname "$0")/.." || exit 1

OUT=$(npx wp-env run tests-cli -- wp eval '$email="codrb-guest-query@example.test"; $old=wc_get_orders(array("billing_email"=>$email,"limit"=>-1)); foreach($old as $o){$o->delete(true);} $order=wc_create_order(); $order->set_billing_email($email); $order->save(); $direct=wc_get_orders(array("billing_email"=>$email,"limit"=>1,"paginate"=>true)); $history=codrb_guest_history($email); $direct_total=(int)$direct->total; $history_count=(int)$history["count"]; $history_unknown=!empty($history["unknown"])?1:0; $order->delete(true); echo "CHECK:" . $direct_total . ":" . $history_count . ":" . $history_unknown . "\n";' 2>/dev/null | grep -a '^CHECK:' | tail -n 1)
[ "$OUT" = "CHECK:1:1:0" ] || { echo "guest-history-check: got [$OUT], expected CHECK:1:1:0" >&2; exit 1; }
echo "guest-history-check: OK"
