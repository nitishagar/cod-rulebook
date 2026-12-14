# SYNTHETIC fixtures — Smart COD shape is UNCONFIRMED (plan Q1)

These fixtures stand in for Smart COD free-edition data until a real store
confirms the actual option keys and schema. Everything here is invented:
file names, option keys, field names, and values. The `"_synthetic": true`
marker inside each file says the same to any tooling that reads them.

Assumed source shape (mapper input):

- `enable_cod_fee`: "yes" | "no"
- `cod_fee_fixed`, `cod_fee_percent`, `cod_fee_min`, `cod_fee_max`: amounts
- `cod_fee_label`: string
- `cod_fee_taxable`: "yes" | "no"
- `hide_cod_postcodes`: comma/newline string or array of postcode patterns
- `hide_cod_min_total`: amount — hide COD below this cart total
- `hide_cod_user_roles`: array of role slugs

Files:

- `options-row.json`: planted under a candidate option key to exercise the
  direct-probe path.
- `backup-upload.json`: posted as the JSON-backup upload (a bad max plus an
  empty role list exercise the skipped-with-reason path).
