<?php

require_once __DIR__ . '/../auth/bootstrap.php';
auth_require_permission('clientes');

require __DIR__ . '/../../config/conexion.php';

$consultaContactos = $conexion->prepare(
    'SELECT c.id, c.nombre, c.celular, c.correo, c.depto, c.id_departamento,
            COALESCE(d.nombre, c.depto) AS departamento, c.puesto, c.activo,
            relaciones.empresa_id, relaciones.empresa, COALESCE(relaciones.empresas_relacionadas, 0) AS empresas_relacionadas
     FROM contactos AS c
     LEFT JOIN catalogo_departamentos AS d ON d.id = c.id_departamento
     LEFT JOIN (
         SELECT ec.id_contacto,
                NULL AS empresa_id,
                GROUP_CONCAT(DISTINCT CONCAT_WS(\' \', COALESCE(NULLIF(TRIM(e.razon_social), \'\'), e.empresa), NULLIF(TRIM(e.regimen_capital), \'\')) ORDER BY e.empresa SEPARATOR \', \') AS empresa,
                COUNT(*) AS empresas_relacionadas
         FROM empresa_contactos AS ec
         INNER JOIN empresas AS e ON e.id_e = ec.id_empresa
         WHERE ec.activo = 1
         GROUP BY ec.id_contacto
     ) AS relaciones ON relaciones.id_contacto = c.id
     ORDER BY c.fecha_creacion DESC, c.id DESC'
);
$consultaContactos->execute();
$result_contactos = $consultaContactos->get_result();
$consultaContactos->close();

// La pagina actual consume $result_contactos durante el renderizado.
mysqli_close($conexion);
?>
