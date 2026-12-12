-- Samakan model lisensi dengan jenis paketnya. Lisensi pada paket internal
-- selalu internal, dan lisensi pada paket jual putus selalu perpetual.
UPDATE licenses l
JOIN packages p ON p.id = l.package_id
SET l.license_type = 'internal',
    l.ends_at = '9999-12-31'
WHERE p.is_internal = 1
  AND l.license_type <> 'internal';

UPDATE licenses l
JOIN packages p ON p.id = l.package_id
SET l.license_type = 'perpetual',
    l.ends_at = '9999-12-31'
WHERE p.is_internal = 0
  AND p.sale_model = 'perpetual'
  AND l.license_type NOT IN ('perpetual', 'internal');
