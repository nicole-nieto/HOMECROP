USE crud_2019;

START TRANSACTION;

CREATE TEMPORARY TABLE simulated_readings (
    fecha DATE NOT NULL,
    ocurrio_el DATETIME NOT NULL PRIMARY KEY,
    temperatura DECIMAL(10,2) NOT NULL,
    n_temp INT NOT NULL,
    humedad DECIMAL(10,2) NOT NULL,
    n_hum INT NOT NULL
);

INSERT INTO simulated_readings (fecha, ocurrio_el, temperatura, n_temp, humedad, n_hum) VALUES
('2026-10-20', '2026-10-20 06:15:00', 18.40, 1001, 72.00, 2001),
('2026-10-21', '2026-10-21 09:42:00', 20.10, 1002, 68.50, 2002),
('2026-10-22', '2026-10-22 13:10:00', 24.80, 1003, 61.20, 2003),
('2026-10-23', '2026-10-23 17:35:00', 27.30, 1004, 55.80, 2004),
('2026-10-24', '2026-10-24 21:05:00', 22.60, 1005, 64.10, 2005),
('2026-10-25', '2026-10-25 05:50:00', 16.90, 1006, 78.40, 2006),
('2026-10-26', '2026-10-26 10:25:00', 21.70, 1007, 66.30, 2007),
('2026-10-27', '2026-10-27 14:45:00', 29.20, 1008, 49.70, 2008),
('2026-10-29', '2026-10-29 19:20:00', 23.50, 1009, 59.60, 2009),
('2026-10-31', '2026-10-31 23:15:00', 19.80, 1010, 73.10, 2010);

INSERT INTO lecturas_eventos (fecha, ocurrio_el, temperatura, n_temp, humedad, n_hum)
SELECT sample.fecha, sample.ocurrio_el, sample.temperatura, sample.n_temp, sample.humedad, sample.n_hum
FROM simulated_readings AS sample
WHERE NOT EXISTS (
    SELECT 1 FROM lecturas_eventos AS existing WHERE existing.ocurrio_el = sample.ocurrio_el
);

INSERT INTO lecturas_diarias (fecha, temperatura, n_temp, humedad, n_hum, updated_at, first_at)
SELECT fecha,
       SUBSTRING_INDEX(GROUP_CONCAT(temperatura ORDER BY ocurrio_el DESC), ',', 1),
       SUBSTRING_INDEX(GROUP_CONCAT(n_temp ORDER BY ocurrio_el DESC), ',', 1),
       SUBSTRING_INDEX(GROUP_CONCAT(humedad ORDER BY ocurrio_el DESC), ',', 1),
       SUBSTRING_INDEX(GROUP_CONCAT(n_hum ORDER BY ocurrio_el DESC), ',', 1),
       MAX(ocurrio_el), MIN(ocurrio_el)
FROM lecturas_eventos
WHERE fecha BETWEEN '2026-10-20' AND '2026-10-31'
GROUP BY fecha
ON DUPLICATE KEY UPDATE
    temperatura = VALUES(temperatura),
    n_temp = VALUES(n_temp),
    humedad = VALUES(humedad),
    n_hum = VALUES(n_hum),
    updated_at = VALUES(updated_at),
    first_at = VALUES(first_at);

DROP TEMPORARY TABLE simulated_readings;
COMMIT;
