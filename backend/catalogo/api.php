<?php
declare(strict_types=1);

require __DIR__ . '/common.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$transaction = false;

// Restringe las altas y ediciones del catálogo al rol administrador.
function catalogo_require_admin(array $user): void
{
    if (($user['rol'] ?? '') !== 'administrador') {
        http_response_code(403);
        echo json_encode(['error' => 'Solo un administrador puede agregar o editar productos y servicios.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Aplica un descuento porcentual o monetario al costo de origen.
function catalogo_discounted_cost(float $cost, string $type, float $value): float
{
    if ($type === 'porcentaje') {
        if ($value > 100) {
            throw new InvalidArgumentException('El descuento no puede exceder 100%.');
        }
        return round($cost * (1 - $value / 100), 2);
    }
    if ($value > $cost) {
        throw new InvalidArgumentException('El descuento monetario no puede exceder el costo.');
    }
    return round($cost - $value, 2);
}

// Valida los conceptos variables que integran el costo operativo de un servicio.
function catalogo_operation_costs(string $json): array
{
    $rows = json_decode($json !== '' ? $json : '[]', true, 50, JSON_THROW_ON_ERROR);
    if (!is_array($rows) || count($rows) > 50) {
        throw new InvalidArgumentException('Los costos de operación no son válidos.');
    }
    $result = [];
    foreach ($rows as $row) {
        $concept = catalogo_text($row['concepto'] ?? '', 120, 'El concepto del costo de operación');
        $amount = catalogo_money($row['importe'] ?? '', 'El importe del costo de operación');
        if ($concept === null && $amount === null) continue;
        if ($concept === null || $amount === null) {
            throw new InvalidArgumentException('Completa el concepto y el importe de cada costo de operación.');
        }
        $plain = strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $concept));
        if (str_contains($plain, 'viatic')) {
            throw new InvalidArgumentException('Los viáticos se cotizan por separado y no forman parte del costo de operación.');
        }
        $result[] = ['concepto' => $concept, 'importe' => $amount];
    }
    return $result;
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InvalidArgumentException('Método no permitido.');
    }
    $input = $method === 'POST' ? $_POST : $_GET;
    $action = (string) ($input['action'] ?? 'form');
    $user = auth_require_login();
    if ($action === 'quote_items') {
        if (!auth_has_permission('comercial', $user)) {
            throw new RuntimeException('No tienes permiso para consultar el catálogo comercial.');
        }
    } else {
        auth_require_permission('productos');
        catalogo_require_admin($user);
    }
    if ($method === 'POST' && !hash_equals($_SESSION['catalogo_comercial_csrf'], (string) ($input['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['error' => 'La sesión del formulario cambió. Recarga la página.']);
        exit;
    }

    require __DIR__ . '/../../config/conexion.php';
    $conexion->set_charset('utf8mb4');

    if ($method === 'GET' && $action === 'quote_items') {
        $result = ['items' => catalogo_rows($conexion, 'SELECT i.id, i.tipo, i.codigo, i.descripcion, i.unidad, i.precio_publico,
            m.nombre AS marca, i.modelo
            FROM catalogo_items_comerciales i
            LEFT JOIN catalogo_marcas_equipo m ON m.id = i.marca_id
            WHERE i.activo = 1 ORDER BY i.codigo, i.id')];
    } elseif ($method === 'GET' && $action === 'form') {
        $type = (string) ($input['type'] ?? '');
        if (!in_array($type, CATALOGO_TIPOS, true)) {
            throw new InvalidArgumentException('El tipo de catálogo no es válido.');
        }
        $id = catalogo_id($input['id'] ?? '', true);
        $item = $id ? catalogo_item($conexion, $id) : null;
        if ($id && (!$item || $item['tipo'] !== $type)) {
            throw new OutOfBoundsException('El registro solicitado no existe.');
        }
        $exchangeSetting = catalogo_rows($conexion, 'SELECT tipo_cambio_usd_mxn FROM catalogo_configuracion_costos WHERE id = 1');
        $categories = catalogo_categories($conexion, $type, false);
        $categories = array_values(array_filter($categories, static fn(array $row): bool =>
            (bool) $row['activo'] || ($item && (int) $row['id'] === (int) $item['categoria_id'])));
        require_once __DIR__ . '/../helpers/cotizacion_condiciones.php';
        $conditions = $type === 'producto' ? cotCondCatalogo($conexion, false) : [];
        $result = ['item' => $item, 'categories' => $categories,
            'conditions' => array_map(static function (array $rows) use ($item): array {
                return array_values(array_filter($rows, static fn(array $r): bool => (bool)$r['activo']
                    || in_array($r['codigo'], [$item['tiempo_entrega_codigo'] ?? null, $item['garantia_codigo'] ?? null], true)));
            }, array_intersect_key($conditions, array_flip(['tiempo','garantia']))),
            'providers' => catalogo_providers($conexion), 'units' => CATALOGO_UNIDADES,
            'brands' => $type === 'producto' ? catalogo_rows($conexion,
                'SELECT id, nombre FROM catalogo_marcas_equipo WHERE activo = 1 OR id = ? ORDER BY nombre',
                'i', [(int) ($item['marca_id'] ?? 0)]) : [],
            'exchange_rate' => $exchangeSetting[0]['tipo_cambio_usd_mxn'] ?? null];
    } elseif ($method === 'GET' && $action === 'exchange_rate') {
        $settings = catalogo_rows($conexion, 'SELECT tipo_cambio_usd_mxn, fuente, fecha_vigencia, updated_by, version
            FROM catalogo_configuracion_costos WHERE id = 1');
        if (!$settings) {
            throw new RuntimeException('No existe la configuración central del tipo de cambio.');
        }
        $count = catalogo_rows($conexion, 'SELECT COUNT(*) AS total FROM catalogo_items_comerciales
            WHERE tipo = \'producto\' AND moneda_costo = \'USD\'');
        $result = ['setting' => $settings[0], 'product_count' => (int) $count[0]['total']];
    } elseif ($method === 'POST' && $action === 'apply_exchange_rate') {
        $rate = catalogo_exchange_rate($input['rate'] ?? '', true);
        $expectedVersion = catalogo_id($input['version'] ?? '');
        $expectedCount = filter_var($input['product_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($expectedCount === false) {
            throw new InvalidArgumentException('No se pudo validar la cantidad de productos que se actualizarán.');
        }
        $conexion->begin_transaction();
        $transaction = true;
        $settings = catalogo_rows($conexion, 'SELECT version FROM catalogo_configuracion_costos WHERE id = 1 FOR UPDATE');
        if (!$settings) {
            throw new RuntimeException('No existe la configuración central del tipo de cambio.');
        }
        if ((int) $settings[0]['version'] !== $expectedVersion) {
            throw new RuntimeException('La tasa central cambió desde que abriste esta pantalla. Recarga y confirma nuevamente.');
        }
        $items = catalogo_rows($conexion, 'SELECT id, codigo, costo_base, descuento_costo_tipo, descuento_costo,
                costo_envio, utilidad_tipo, utilidad_valor
            FROM catalogo_items_comerciales
            WHERE tipo = \'producto\' AND moneda_costo = \'USD\'
            ORDER BY id FOR UPDATE');
        if (count($items) !== (int) $expectedCount) {
            throw new RuntimeException('Cambió la cantidad de productos en USD desde que abriste esta pantalla. Recarga y confirma nuevamente.');
        }
        foreach ($items as $item) {
            if ($item['costo_base'] === null) {
                throw new InvalidArgumentException('El producto ' . $item['codigo'] . ' no tiene un costo base y no se actualizó ningún producto.');
            }
            $discountedCost = catalogo_discounted_cost(
                (float) $item['costo_base'],
                (string) $item['descuento_costo_tipo'],
                (float) $item['descuento_costo']
            );
            $realCost = round($discountedCost * (float) $rate + (float) $item['costo_envio'], 2);
            $calculatedPrice = catalogo_sale_price($realCost, (string) $item['utilidad_tipo'], (float) $item['utilidad_valor']);
            catalogo_query($conexion, 'UPDATE catalogo_items_comerciales
                SET tipo_cambio = ?, costo_real = ?, precio_calculado = ?, precio_actualizado_at = CURRENT_TIMESTAMP,
                    version = version + 1
                WHERE id = ?', 'sddi', [$rate, $realCost, $calculatedPrice, (int) $item['id']])->close();
        }
        catalogo_query($conexion, 'UPDATE catalogo_configuracion_costos
            SET tipo_cambio_usd_mxn = ?, fuente = \'Manual\', fecha_vigencia = CURRENT_TIMESTAMP,
                updated_by = ?, version = version + 1
            WHERE id = 1', 'si', [$rate, (int) $user['id']])->close();
        $conexion->commit();
        $transaction = false;
        $result = ['rate' => $rate, 'product_count' => count($items)];
    } elseif ($method === 'POST' && $action === 'brand_add') {
        $name = catalogo_text($input['name'] ?? '', 100, 'El nombre de la marca', true);
        catalogo_query($conexion, 'INSERT INTO catalogo_marcas_equipo (nombre, activo) VALUES (?, 1)
            ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), activo = 1', 's', [$name])->close();
        $brandId = (int) $conexion->insert_id;
        $brands = catalogo_rows($conexion, 'SELECT id, nombre FROM catalogo_marcas_equipo WHERE id = ? AND activo = 1',
            'i', [$brandId]);
        if (!$brands) {
            throw new RuntimeException('No se pudo recuperar la marca agregada.');
        }
        $result = ['brand' => $brands[0]];
    } elseif ($method === 'POST' && $action === 'category_add') {
        $type = (string) ($input['type'] ?? '');
        if (!in_array($type, CATALOGO_TIPOS, true)) {
            throw new InvalidArgumentException('El tipo de categoría no es válido.');
        }
        $name = catalogo_text($input['name'] ?? '', 100, 'El nombre de la categoría', true);
        $existing = catalogo_rows($conexion, 'SELECT id, tipo, nombre, clave, activo
            FROM catalogo_categorias_comerciales WHERE tipo = ? AND nombre = ?', 'ss', [$type, $name]);
        if ($existing) {
            if (!(int) $existing[0]['activo']) {
                catalogo_query($conexion, 'UPDATE catalogo_categorias_comerciales SET activo = 1 WHERE id = ?',
                    'i', [(int) $existing[0]['id']])->close();
                $existing[0]['activo'] = 1;
            }
            $result = ['category' => $existing[0]];
        } else {
            $key = catalogo_category_key($conexion, $type, $name);
            catalogo_query($conexion, 'INSERT INTO catalogo_categorias_comerciales (tipo, nombre, clave)
                VALUES (?, ?, ?)', 'sss', [$type, $name, $key])->close();
            $result = ['category' => ['id' => $conexion->insert_id, 'tipo' => $type,
                'nombre' => $name, 'clave' => $key, 'activo' => 1]];
        }
    } elseif ($method === 'POST' && $action === 'save') {
        $type = (string) ($input['type'] ?? '');
        if (!in_array($type, CATALOGO_TIPOS, true)) {
            throw new InvalidArgumentException('El tipo de registro no es válido.');
        }
        $id = catalogo_id($input['id'] ?? '', true);
        $version = catalogo_id($input['version'] ?? '', true);
        $categoryId = catalogo_id($input['category_id'] ?? null);
        $providerId = catalogo_id($input['provider_id'] ?? '', true);
        $brandId = $type === 'producto' ? catalogo_id($input['brand_id'] ?? '', true) : null;
        $model = $type === 'producto' ? catalogo_text($input['model'] ?? '', 100, 'El modelo') : null;
        require_once __DIR__ . '/../helpers/cotizacion_condiciones.php';
        $deliveryCode = $type === 'producto' ? trim((string)($input['delivery_type'] ?? '')) : '';
        $guaranteeCode = $type === 'producto' ? trim((string)($input['guarantee_type'] ?? '')) : '';
        $deliveryType = ''; $guaranteeDuration = null; $guaranteeUnit = null;
        if ($type === 'producto') {
            $conditions = cotCondCatalogo($conexion, false);
            $existing = !empty($id) ? catalogo_item($conexion, $id) : null;
            foreach (['tiempo'=>$deliveryCode, 'garantia'=>$guaranteeCode] as $group => $code) {
                if ($code === '') continue;
                $option = $conditions[$group][$code] ?? null;
                $oldCode = $existing[$group === 'tiempo' ? 'tiempo_entrega_codigo' : 'garantia_codigo'] ?? '';
                if (!$option || (!(int)$option['activo'] && $oldCode !== $code)) {
                    throw new InvalidArgumentException('La condición comercial seleccionada ya no está disponible.');
                }
                if ($group === 'tiempo') $deliveryType = $option['comportamiento'];
                elseif ($option['comportamiento'] === 'vigencia') {
                    $guaranteeDuration = filter_var($input['guarantee_duration'] ?? null, FILTER_VALIDATE_INT,
                        ['options'=>['min_range'=>1,'max_range'=>65535]]);
                    $guaranteeUnit = $input['guarantee_unit'] ?? '';
                    if (!$guaranteeDuration || !in_array($guaranteeUnit, ['dias','meses'], true)) {
                        throw new InvalidArgumentException('Indica la vigencia y unidad de la garantía.');
                    }
                }
            }
        }
        $deliveryQuantity = null;
        if ($type === 'producto' && $deliveryType !== '') {
            if ($deliveryType === 'inmediato') $deliveryType = null;
        }
        if ($type === 'producto' && in_array($deliveryType, ['dias_habiles', 'semanas'], true)) {
            $deliveryQuantity = filter_var($input['delivery_quantity'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($deliveryQuantity === false) {
                throw new InvalidArgumentException('El plazo debe ser un número entre 1 y 65 535.');
            }
        } else {
            $deliveryType = null;
        }
        $description = catalogo_text($input['description'] ?? '', 10000, 'La descripción', true);
        $unit = catalogo_text($input['unit'] ?? '', 30, 'La unidad', true);
        if (!in_array($unit, CATALOGO_UNIDADES, true)) {
            throw new InvalidArgumentException('Selecciona una unidad válida.');
        }
        $publicPrice = (float) catalogo_money($input['public_price'] ?? '', 'El precio público final', true);
        $thirdParty = $type === 'servicio' && (string) ($input['third_party'] ?? '') === '1';
        $discountType = (string) ($input['cost_discount_type'] ?? 'porcentaje');
        if (!in_array($discountType, ['porcentaje', 'monto'], true)) {
            throw new InvalidArgumentException('El tipo de descuento no es válido.');
        }
        $utilityType = (string) ($input['utility_type'] ?? 'porcentaje');
        if (!in_array($utilityType, ['porcentaje', 'monto'], true)) {
            throw new InvalidArgumentException('El tipo de utilidad no es válido.');
        }
        $discount = (float) catalogo_money($input['cost_discount'] ?? '0', 'El descuento', true);
        $utility = (float) catalogo_money($input['utility_value'] ?? '0', 'La utilidad', true);
        $active = (string) ($input['active'] ?? '1') === '0' ? 0 : 1;
        $categories = catalogo_rows($conexion, 'SELECT id, clave FROM catalogo_categorias_comerciales
            WHERE id = ? AND tipo = ? AND (activo = 1 OR id = (SELECT categoria_id FROM catalogo_items_comerciales WHERE id = ?))',
            'isi', [$categoryId, $type, $id ?? 0]);
        if (!$categories) {
            throw new InvalidArgumentException('Selecciona una categoría vigente.');
        }
        if ($providerId !== null && !catalogo_rows($conexion, 'SELECT id_e FROM empresas
            WHERE id_e = ? AND rol IN (\'Proveedor\', \'Cliente-Proveedor\')', 'i', [$providerId])) {
            throw new InvalidArgumentException('El proveedor seleccionado no está disponible.');
        }
        if ($brandId !== null && !catalogo_rows($conexion,
            'SELECT id FROM catalogo_marcas_equipo WHERE id = ? AND (activo = 1 OR id =
                (SELECT marca_id FROM catalogo_items_comerciales WHERE id = ?))', 'ii', [$brandId, $id ?? 0])) {
            throw new InvalidArgumentException('La marca seleccionada no está disponible.');
        }
        if ($thirdParty && $providerId === null) {
            throw new InvalidArgumentException('Selecciona el proveedor del servicio de un tercero.');
        }
        $operationCosts = $type === 'servicio'
            ? catalogo_operation_costs((string) ($input['operation_costs'] ?? '[]')) : [];
        $operationTotal = round(array_sum(array_map(static fn(array $row): float => (float) $row['importe'], $operationCosts)), 2);
        if ($type === 'producto') {
            $currency = (string) ($input['currency'] ?? 'MXN');
            if (!in_array($currency, ['MXN', 'USD'], true)) {
                throw new InvalidArgumentException('Selecciona una moneda válida.');
            }
            $centralRate = $currency === 'USD'
                ? catalogo_rows($conexion, 'SELECT tipo_cambio_usd_mxn FROM catalogo_configuracion_costos WHERE id = 1')
                : [];
            $exchangeRate = $currency === 'USD' && !empty($centralRate[0]['tipo_cambio_usd_mxn'])
                ? catalogo_exchange_rate($centralRate[0]['tipo_cambio_usd_mxn'], true)
                : catalogo_exchange_rate($input['exchange_rate'] ?? '', $currency === 'USD');
            $baseCost = (float) catalogo_money($input['base_cost'] ?? '', 'El costo de compra', true);
            $shippingCost = (float) catalogo_money($input['shipping_cost'] ?? '0', 'El costo de envío', true);
            $thirdPartyCost = null;
            $realCost = catalogo_discounted_cost($baseCost, $discountType, $discount);
            $realCost = round($realCost * ($currency === 'USD' ? (float) $exchangeRate : 1) + $shippingCost, 2);
        } else {
            $currency = 'MXN';
            $exchangeRate = null;
            $utilityType = 'porcentaje';
            $baseCost = 0.0;
            $shippingCost = 0.0;
            if ($thirdParty) {
                $thirdPartyCost = (float) catalogo_money($input['third_party_cost'] ?? '', 'El costo del tercero', true);
                $externalRealCost = catalogo_discounted_cost($thirdPartyCost, $discountType, $discount);
            } else {
                $thirdPartyCost = null;
                $discount = 0.0;
                $externalRealCost = 0.0;
            }
            $realCost = round($externalRealCost + $operationTotal, 2);
        }
        $calculatedPrice = catalogo_sale_price($realCost, $utilityType, $utility);

        $conexion->begin_transaction();
        $transaction = true;
        if ($id) {
            $current = catalogo_rows($conexion, 'SELECT id, tipo, version FROM catalogo_items_comerciales
                WHERE id = ? FOR UPDATE', 'i', [$id]);
            if (!$current || $current[0]['tipo'] !== $type) {
                throw new OutOfBoundsException('El registro solicitado no existe.');
            }
            if ((int) $version !== (int) $current[0]['version']) {
                throw new RuntimeException('Otra edición modificó este registro. Recarga antes de guardar.');
            }
            catalogo_query($conexion, 'UPDATE catalogo_items_comerciales SET categoria_id = ?, proveedor_id = ?,
                descripcion = ?, unidad = ?, moneda_costo = ?, tipo_cambio = ?, costo_base = ?, es_tercero = ?,
                costo_tercero = ?, descuento_costo_tipo = ?, descuento_costo = ?, costo_envio = ?, costo_real = ?,
                costo_operacion_total = ?, utilidad_tipo = ?, utilidad_valor = ?, precio_calculado = ?,
                precio_publico = ?, precio_actualizado_at = CURRENT_TIMESTAMP, activo = ?, version = version + 1
                WHERE id = ?', 'iisssssissssssssssii', [$categoryId, $providerId, $description, $unit, $currency,
                $exchangeRate, $baseCost, $thirdParty ? 1 : 0, $thirdPartyCost, $discountType, $discount,
                $shippingCost, $realCost, $operationTotal, $utilityType, $utility, $calculatedPrice, $publicPrice, $active, $id])->close();
        } else {
            $temporaryCode = 'TMP-' . bin2hex(random_bytes(8));
            catalogo_query($conexion, 'INSERT INTO catalogo_items_comerciales
                (tipo, codigo, categoria_id, proveedor_id, descripcion, unidad, moneda_costo, tipo_cambio,
                 costo_base, es_tercero, costo_tercero, descuento_costo_tipo, descuento_costo, costo_envio, costo_real,
                 costo_operacion_total, utilidad_tipo, utilidad_valor, precio_calculado, precio_publico,
                 precio_actualizado_at, maneja_inventario, activo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, ?, ?)',
                'ssiisssssissssssssssii', [$type, $temporaryCode, $categoryId, $providerId, $description, $unit,
                $currency, $exchangeRate, $baseCost, $thirdParty ? 1 : 0, $thirdPartyCost, $discountType,
                $discount, $shippingCost, $realCost, $operationTotal, $utilityType, $utility, $calculatedPrice, $publicPrice,
                $type === 'producto' ? 1 : 0, $active])->close();
            $id = (int) $conexion->insert_id;
            $prefix = $type === 'producto' ? 'PRD' : 'SRV';
            $code = sprintf('%s-%s-%05d', $prefix, $categories[0]['clave'], $id);
            catalogo_query($conexion, 'UPDATE catalogo_items_comerciales SET codigo = ? WHERE id = ?',
                'si', [$code, $id])->close();
        }
        catalogo_query($conexion, 'UPDATE catalogo_items_comerciales
            SET marca_id = ?, modelo = ?, tiempo_entrega_tipo = ?, tiempo_entrega_cantidad = ? WHERE id = ?',
            'issii', [$brandId, $model, $deliveryType === 'dias_habiles' ? 'dias' : $deliveryType, $deliveryQuantity, $id])->close();
        catalogo_query($conexion, 'UPDATE catalogo_items_comerciales SET tiempo_entrega_codigo=?, garantia_codigo=?,
            garantia_vigencia=?, garantia_unidad=? WHERE id=?', 'ssisi',
            [$deliveryCode ?: null, $guaranteeCode ?: null, $guaranteeDuration, $guaranteeUnit, $id])->close();
        catalogo_query($conexion, 'DELETE FROM catalogo_item_costos_operacion WHERE catalogo_item_id = ?', 'i', [$id])->close();
        foreach ($operationCosts as $position => $row) {
            catalogo_query($conexion, 'INSERT INTO catalogo_item_costos_operacion
                (catalogo_item_id, posicion, concepto, importe) VALUES (?, ?, ?, ?)', 'iiss',
                [$id, $position + 1, $row['concepto'], $row['importe']])->close();
        }
        $result = ['item' => catalogo_item($conexion, $id)];
        $conexion->commit();
        $transaction = false;
    } else {
        throw new InvalidArgumentException('Acción no válida.');
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if ($transaction && isset($conexion)) {
        $conexion->rollback();
    }
    $status = 500;
    $message = 'No se pudo completar la operación del catálogo.';
    if ($error instanceof InvalidArgumentException || $error instanceof JsonException) {
        $status = 422;
        $message = $error->getMessage();
    } elseif ($error instanceof OutOfBoundsException) {
        $status = 404;
        $message = $error->getMessage();
    } elseif ($error instanceof RuntimeException) {
        $status = 409;
        $message = $error->getMessage();
    } else {
        error_log('Catálogo comercial: ' . get_class($error) . ' en línea ' . $error->getLine() . ': ' . $error->getMessage());
    }
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conexion) && $conexion instanceof mysqli) {
        $conexion->close();
    }
}
