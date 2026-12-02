/*
================================================================================
  Usuario sgth_lectura — el SGTH lee de Olympo con él los roles de pago y los
  bienes en custodia
  Base: la de Olympo (en producción, GAD_ESMERALDAS). Lo ejecuta un
  superusuario o el dueño de las tablas (odoo), conectado a esa base.

  El SGTH muestra al servidor sus propios roles de pago y los bienes que tiene
  a su cargo (docs/diseno-bienes-olympo.md). No escribe nada en Olympo: los
  bienes se siguen asignando, traspasando y dando de baja allá. Por eso este
  usuario:

  - lee solo las columnas que hacen falta, no las tablas enteras. De
    hr_employee, por ejemplo, ve el nombre, la cédula, el correo, la unidad y
    si está activo, pero no la dirección, la cuenta bancaria ni nada más del
    empleado;
  - tiene toda transacción en solo lectura, aunque alguien le diera después
    más permisos por error;
  - corta cualquier consulta que pase de 15 segundos y abre como mucho 10
    conexiones, para no cargar a Olympo.

  Antes de ejecutarlo: reemplazar <CONTRASENA> por una contraseña larga y
  aleatoria, y ponerla en el .env del SGTH como DB_OLYMPO_PASSWORD, con
  DB_OLYMPO_USERNAME=sgth_lectura.

  Si el SGTH necesita una columna más, hay que agregarla aquí y volver a
  ejecutarlo: sin ella, la consulta falla con «permission denied».

  Idempotente: si el usuario ya existe no lo toca; los GRANT y los ALTER se
  pueden repetir.
================================================================================
*/
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'sgth_lectura') THEN
        CREATE ROLE sgth_lectura LOGIN PASSWORD '<CONTRASENA>';
    END IF;
END
$$;

ALTER ROLE sgth_lectura SET default_transaction_read_only = on;
ALTER ROLE sgth_lectura SET statement_timeout = '15s';
ALTER ROLE sgth_lectura CONNECTION LIMIT 10;

-- La base se llama distinto en producción y en desarrollo.
DO $$
BEGIN
    EXECUTE format('GRANT CONNECT ON DATABASE %I TO sgth_lectura', current_database());
END
$$;

GRANT USAGE ON SCHEMA public TO sgth_lectura;

-- El rol: cabecera, lote, tipo de nómina y período.
GRANT SELECT (id, employee_id, payslip_run_id, state, company_id, department_id, job_id, contract_id)
    ON public.hr_payslip TO sgth_lectura;
GRANT SELECT (id, payroll_type_id, period_id, notes) ON public.hr_payslip_run TO sgth_lectura;
GRANT SELECT (id, code, name) ON public.base_element TO sgth_lectura;
GRANT SELECT (id, date_start, date_stop) ON public.account_period TO sgth_lectura;

-- Las líneas y qué concepto es cada una.
GRANT SELECT (id, slip_id, salary_rule_id, sequence, total) ON public.hr_payslip_line TO sgth_lectura;
GRANT SELECT (id, name, category_id, appears_on_confidential) ON public.hr_salary_rule TO sgth_lectura;
GRANT SELECT (id, category_type) ON public.hr_salary_rule_category TO sgth_lectura;

-- El encabezado: quién, dónde trabaja y desde cuándo.
GRANT SELECT (id, name, identification_id, passport_id, work_email) ON public.hr_employee TO sgth_lectura;
GRANT SELECT (id, complete_name) ON public.hr_department TO sgth_lectura;
GRANT SELECT (id, name) ON public.hr_job TO sgth_lectura;
GRANT SELECT (id, date_admission_institution) ON public.hr_contract TO sgth_lectura;
GRANT SELECT (id, name) ON public.res_company TO sgth_lectura;

-- ── Los bienes (agregado el 2-12-2026) ──────────────────────────────────────
-- Para «Mis bienes», la consulta de TIC y la salida del servidor. Si el
-- usuario ya existía, basta con volver a ejecutar el script: los GRANT de
-- arriba se repiten sin cambiar nada y estos se suman.

-- El bien, su categoría y dónde está. El valor es el de compra, tal como se
-- registró: no se lee nada de la depreciación ni de la contabilidad.
GRANT SELECT (id, code, codeant, name, category_id, location_id, department_id, purchase_date, purchase_value, active)
    ON public.account_asset_asset TO sgth_lectura;
GRANT SELECT (id, name) ON public.account_asset_category TO sgth_lectura;
GRANT SELECT (id, name) ON public.stock_asset TO sgth_lectura;

-- Quién lo tiene a su cargo, y la unidad y el estado de esa persona. De la
-- unidad, el nombre corto: el completo repite la jerarquía varias veces.
GRANT SELECT (asset_id, employee_id) ON public.asset_employee TO sgth_lectura;
GRANT SELECT (department_id, active) ON public.hr_employee TO sgth_lectura;
GRANT SELECT (name) ON public.hr_department TO sgth_lectura;

-- Los traspasos: desde cuándo lo tiene, con qué documento, de quién y a
-- quién o a qué ubicación. De los custodios externos (res_partner) solo se
-- sabe que lo son: su nombre no se lee.
GRANT SELECT (id, date, state, document_number, previous_custody_id, previous_custody_ext_id, destination_id)
    ON public.asset_transaction_transfer TO sgth_lectura;
GRANT SELECT (asset_id, asset_transaction_transfer_id) ON public.asset_transaction_transfer_lines TO sgth_lectura;
GRANT SELECT (asset_transaction_transfer_id, hr_employee_id)
    ON public.asset_transaction_transfer_hr_employee_rel TO sgth_lectura;
GRANT SELECT (asset_transaction_transfer_id)
    ON public.asset_transaction_transfer_res_partner_rel TO sgth_lectura;
