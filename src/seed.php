<?php
// Instalación: estructura base + (opcional) datos de demostración ficticios.

function seed_demo($demo = true) {
    install_schema();
    db()->beginTransaction();
    seed_base();
    if ($demo) seed_demo_data();
    db()->commit();
}

function seed_base() {
    insert('logia', ['id' => 1, 'nombre' => 'Loja Acácia', 'numero' => '000', 'oriente' => 'São Paulo', 'jurisdiccion' => 'Grande Loja (completar)',
        'rito' => 'Escocês Antigo e Aceito', 'fundacion' => '', 'direccion' => '', 'dias_tenida' => 'Terças-feiras 20:00 h', 'email' => '', 'telefono' => '', 'descripcion' => '']);
    $cargos = ['Venerável Mestre', 'Primeiro Vigilante', 'Segundo Vigilante', 'Orador', 'Secretário', 'Tesoureiro', 'Hospitaleiro',
        'Mestre de Cerimônias', 'Primeiro Experto', 'Segundo Experto', 'Guarda do Templo', 'Bibliotecário', 'Porta-Estandarte',
        'Tesoureiro Adjunto', 'Subtesoureiro', 'Arquiteto Revisor'];
    foreach ($cargos as $i => $c) insert('cargos', ['nombre' => $c, 'orden' => $i + 1]);
    seed_permisos();
    foreach (['cuota_monto' => '12500', 'cuota_vto_dia' => '10', 'anio_masonico_mes' => '3', 'asistencia_minima' => '60', 'pie_documentos' => ''] as $k => $v) setting_set($k, $v);
    insert('usuarios', ['email' => 'admin@acacia.local', 'pass_hash' => password_hash('admin1234', PASSWORD_DEFAULT), 'rol' => 'admin', 'activo' => 1, 'hermano_id' => null]);
}

function seed_demo_data() {
    mt_srand(810);
    $ap = ['Acosta', 'Benítez', 'Cabrera', 'Domínguez', 'Escobar', 'Fernández', 'Giménez', 'Herrera', 'Ibarra', 'Juárez', 'Ledesma', 'Medina', 'Navarro', 'Ojeda', 'Paz',
        'Quiroga', 'Ríos', 'Sosa', 'Toledo', 'Urquiza', 'Vera', 'Zárate', 'Aguirre', 'Bustos', 'Correa', 'Díaz', 'Ferreyra', 'Godoy', 'Luna', 'Molina', 'Núñez', 'Ortiz',
        'Peralta', 'Romero', 'Suárez', 'Torres', 'Vega', 'Villalba', 'Arias', 'Blanco', 'Castro', 'Figueroa', 'Gutiérrez', 'Morales', 'Ruiz'];
    $nom = ['Martín', 'Pablo', 'Diego', 'Lucas', 'Javier', 'Hernán', 'Gustavo', 'Sergio', 'Fernando', 'Matías', 'Andrés', 'Ricardo', 'Nicolás', 'Tomás', 'Alejandro',
        'Raúl', 'Esteban', 'Federico', 'Gabriel', 'Ignacio', 'Julián', 'Leandro', 'Marcelo', 'Osvaldo', 'Rodrigo'];
    $prof = ['Advogado', 'Contador', 'Engenheiro', 'Médico', 'Professor', 'Comerciante', 'Arquiteto', 'Programador', 'Eletricista', 'Bancário', 'Psicólogo', 'Tabelião'];
    $hoy = time(); $hs = [];
    foreach ($ap as $i => $a) {
        $g = $i < 30 ? 3 : ($i < 38 ? 2 : 1);
        $ini = date('Y-m-d', strtotime('-' . ($g === 3 ? mt_rand(4, 25) : ($g === 2 ? 2 : 1)) . ' years -' . mt_rand(0, 300) . ' days', $hoy));
        $aum = $g >= 2 ? date('Y-m-d', strtotime($ini . ' +1 year')) : null;
        $exa = $g === 3 ? date('Y-m-d', strtotime($ini . ' +2 years')) : null;
        $estado = $i >= 42 ? ['licencia', 'art201', 'renuncia'][$i - 42] : 'activo';
        $nac = date('Y-m-d', strtotime('-' . mt_rand(24, 72) . ' years -' . mt_rand(0, 364) . ' days', $hoy));
        if ($i % 9 === 0) $nac = date('Y', strtotime('-' . mt_rand(25, 65) . ' years')) . '-' . date('m') . '-' . sprintf('%02d', mt_rand(1, 28));
        $n = $nom[$i % count($nom)];
        $slug = strtolower(strtr($n . '.' . $a, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
        $calles = ['Av. Corrientes', 'Av. Rivadavia', 'Av. Santa Fe', 'Av. Cabildo', 'Lavalle', 'Tucumán', 'Av. Belgrano', 'Juramento'];
        $hid = insert('hermanos', ['apellido' => $a, 'nombres' => $n, 'matricula' => (string) mt_rand(20000, 110000), 'dni' => (string) mt_rand(14000000, 45000000), 'nacimiento' => $nac,
            'email' => $slug . '@ejemplo.com', 'telefono' => '11 ' . mt_rand(4000, 6999) . '-' . mt_rand(1000, 9999),
            'direccion' => $i % 4 === 3 ? '' : $calles[$i % count($calles)] . ' ' . mt_rand(100, 5000) . ', CABA', 'profesion' => $prof[$i % count($prof)], 'grado' => $g, 'estado' => $estado, 'fecha_iniciacion' => $ini, 'fecha_aumento' => $aum,
            'fecha_exaltacion' => $exa, 'foto' => null, 'notas' => null, 'created_at' => now()]);
        insert('incorporaciones', ['hermano_id' => $hid, 'tipo' => 'iniciacion', 'fecha' => $ini, 'acta' => (string) mt_rand(100, 900), 'notas' => '']);
        if ($aum) insert('incorporaciones', ['hermano_id' => $hid, 'tipo' => 'aumento', 'fecha' => $aum, 'acta' => (string) mt_rand(100, 900), 'notas' => '']);
        if ($exa) insert('incorporaciones', ['hermano_id' => $hid, 'tipo' => 'exaltacion', 'fecha' => $exa, 'acta' => (string) mt_rand(100, 900), 'notas' => '']);
        if ($estado !== 'activo') insert('actividad', ['hermano_id' => $hid, 'estado' => $estado, 'fecha' => date('Y-m-d', strtotime('-3 months')), 'motivo' => 'Dado de demonstração']);
        $hs[] = ['id' => $hid, 'g' => $g, 'estado' => $estado];
    }
    // Oficialidad
    $desde = date('Y') . '-03-01'; if (date('n') < 3) $desde = (date('Y') - 1) . '-03-01';
    foreach (rows('SELECT id FROM cargos ORDER BY orden') as $k => $c) insert('cargo_asignaciones', ['cargo_id' => $c['id'], 'hermano_id' => $hs[$k]['id'], 'desde' => $desde, 'hasta' => null, 'notas' => '']);
    foreach ([20, 25, 28] as $k) insert('miembros_especiales', ['hermano_id' => $hs[$k]['id'], 'categoria' => 'Honorário', 'desde' => '2019-06-24', 'notas' => '']);
    // Ex Venerables Maestros
    $vm = val("SELECT id FROM cargos WHERE nombre = 'Venerável Mestre'");
    foreach ([[6, 2016], [12, 2019]] as [$k, $y]) insert('cargo_asignaciones', ['cargo_id' => $vm, 'hermano_id' => $hs[$k]['id'], 'desde' => "$y-03-01", 'hasta' => ($y + 2) . '-02-28', 'notas' => '']);
    insert('delegados', ['hermano_id' => $hs[1]['id'], 'ante' => 'Grande Assembleia', 'desde' => $desde, 'hasta' => null, 'notas' => '']);

    // Usuarios de prueba (uno por rol)
    $demo = [[0, 'venerable@ejemplo.com'], [5, 'tesorero@ejemplo.com'], [4, 'secretario@ejemplo.com'], [32, 'companero@ejemplo.com'], [40, 'aprendiz@ejemplo.com']];
    foreach ($demo as [$idx, $mail]) insert('usuarios', ['email' => $mail, 'hermano_id' => $hs[$idx]['id'], 'pass_hash' => password_hash('demo1234', PASSWORD_DEFAULT), 'rol' => 'usuario', 'activo' => 1]);

    // Tenidas: semanales (martes) del último año + 3 próximas
    $d = strtotime('last tuesday', strtotime('-11 months'));
    while ($d < $hoy) {
        $g = date('j', $d) <= 7 ? 3 : (date('j', $d) <= 14 ? 2 : 1);
        $tid = insert('tenidas', ['fecha' => date('Y-m-d', $d), 'hora' => '20:00', 'tipo' => 'Ordinária', 'grado' => $g, 'orden_dia' => "Leitura da ata anterior\nExpediente\nTrabalhos do grau\nTronco de Beneficência", 'estado' => 'realizada', 'acta' => 'Sessão realizada normalmente.']);
        foreach ($hs as $k => $h) {
            if ($h['estado'] !== 'activo' || $h['g'] < $g) continue;
            $prob = 45 + ($k * 7) % 50; $r = mt_rand(1, 100);
            insert('asistencias', ['tenida_id' => $tid, 'hermano_id' => $h['id'], 'presente' => $r <= $prob ? 1 : 0, 'justificada' => ($r > $prob && $r % 3 === 0) ? 1 : 0]);
        }
        $d = strtotime('+1 week', $d);
    }
    for ($i = 0; $i < 3; $i++) insert('tenidas', ['fecha' => date('Y-m-d', strtotime('+' . $i . ' week', strtotime('next tuesday'))), 'hora' => '20:00', 'tipo' => $i === 2 ? 'Magna' : 'Ordinária', 'grado' => 1,
        'orden_dia' => "Leitura da ata anterior\nPrancha do Orador\nTronco de Beneficência", 'estado' => 'convocada', 'acta' => null]);

    // Tesorería: cuotas de los últimos 12 meses y pagos
    $monto = 12500;
    for ($m = 11; $m >= 0; $m--) {
        $per = date('Y-m', strtotime("first day of -$m months"));
        foreach ($hs as $h) if ($h['estado'] === 'activo') insert('cuotas', ['hermano_id' => $h['id'], 'periodo' => $per, 'concepto' => 'Mensalidade', 'monto' => $monto, 'vencimiento' => "$per-10"]);
    }
    foreach ($hs as $k => $h) {
        if ($h['estado'] !== 'activo') continue;
        $meses = $k % 3 === 0 ? mt_rand(3, 9) : 12 - ($k % 4 === 0 ? mt_rand(1, 3) : 0);
        for ($i = 0; $i < $meses; $i++) {
            $f = date('Y-m', strtotime('first day of -' . (11 - $i) . ' months')) . '-' . sprintf('%02d', mt_rand(1, 20));
            $mid = insert('movimientos', ['cuenta' => 'tesoro', 'fecha' => $f, 'tipo' => 'ingreso', 'concepto' => 'Pagamento de mensalidade', 'monto' => $monto, 'hermano_id' => $h['id'], 'comprobante' => '']);
            insert('pagos', ['hermano_id' => $h['id'], 'fecha' => $f, 'monto' => $monto, 'concepto' => 'Mensalidade', 'movimiento_id' => $mid]);
        }
    }
    for ($m = 11; $m >= 0; $m--) {
        $p = date('Y-m', strtotime("first day of -$m months"));
        insert('movimientos', ['cuenta' => 'tesoro', 'fecha' => "$p-05", 'tipo' => 'egreso', 'concepto' => 'Aluguel do templo', 'monto' => 180000, 'hermano_id' => null, 'comprobante' => '']);
        insert('movimientos', ['cuenta' => 'tesoro', 'fecha' => "$p-12", 'tipo' => 'egreso', 'concepto' => 'Capitação à Grande Loja', 'monto' => 95000, 'hermano_id' => null, 'comprobante' => '']);
        insert('movimientos', ['cuenta' => 'tesoro', 'fecha' => "$p-20", 'tipo' => 'egreso', 'concepto' => 'Ágape', 'monto' => mt_rand(20000, 45000), 'hermano_id' => null, 'comprobante' => '']);
        insert('movimientos', ['cuenta' => 'beneficencia', 'fecha' => "$p-15", 'tipo' => 'ingreso', 'concepto' => 'Coleta do Tronco', 'monto' => mt_rand(15000, 30000), 'hermano_id' => null, 'comprobante' => '']);
        if ($m % 3 === 0) insert('movimientos', ['cuenta' => 'beneficencia', 'fecha' => "$p-25", 'tipo' => 'egreso', 'concepto' => 'Doação a refeitório comunitário', 'monto' => 40000, 'hermano_id' => null, 'comprobante' => '']);
    }
    insert('movimientos', ['cuenta' => 'tesoro', 'fecha' => date('Y-m-d', strtotime('-12 months')), 'tipo' => 'ingreso', 'concepto' => 'Saldo inicial', 'monto' => 900000, 'hermano_id' => null, 'comprobante' => '']);

    // Contenidos varios
    foreach ([['Fundação da Loja', '-6 years -2 months', 1], ['Instalação de Autoridades', '-9 months', 0], ['Sessão branca aberta às famílias', '-5 months', 0], ['Iniciação de dois novos aprendizes', '-2 months', 0]] as [$t, $r, $rec])
        insert('hechos', ['fecha' => date('Y-m-d', strtotime($r)), 'titulo' => null, 'descripcion' => $t, 'recordatorio' => $rec, 'archivo' => null]);
    foreach ([['Ágape de fim de ano', '+2 weeks', 1], ['Reunião de Mestres', '+10 days', 3], ['Visita a Loja irmã', '+1 month', 1]] as [$t, $r, $g])
        insert('eventos', ['fecha' => date('Y-m-d', strtotime($r)), 'hora' => '21:00', 'titulo' => $t, 'lugar' => 'Templo', 'descripcion' => '', 'grado_min' => $g,
            'inicio' => date('Y-m-d', strtotime($r)) . 'T21:00', 'fin' => date('Y-m-d', strtotime($r)) . 'T23:30', 'categoria' => $t === 'Reunião de Mestres' ? 'Reunião' : ($t === 'Ágape de fim de ano' ? 'Ágape' : 'Visita')]);
    insert('resoluciones', ['numero' => '01/' . date('Y'), 'fecha' => date('Y-m-d', strtotime('-4 months')), 'titulo' => 'Atualização do valor da mensalidade', 'texto' => 'Fica fixada a mensalidade em $12.500.']);
    foreach ([['Regimento interno', 'documento', 1], ['Liturgia do grau de Companheiro', 'documento', 2], ['O simbolismo da pedra bruta', 'plancha', 1], ['A cadeia de união', 'plancha', 3]] as $k => [$t, $c, $g])
        insert('documentos', ['categoria' => $c, 'titulo' => $t, 'autor_id' => $c === 'plancha' ? $hs[$k + 6]['id'] : null, 'fecha' => date('Y-m-d', strtotime('-' . ($k + 1) . ' months')), 'archivo' => null, 'url' => null, 'grado_min' => $g, 'descripcion' => '']);
    insert('documentos', ['categoria' => 'video', 'titulo' => 'Palestra: história da maçonaria', 'autor_id' => null, 'fecha' => today(), 'archivo' => null, 'url' => 'https://www.youtube.com/', 'grado_min' => 1, 'descripcion' => '']);
    foreach ([['Colunas do templo', 2, 'Bom'], ['Malhete', 3, 'Bom'], ['Espadas cerimoniais', 12, 'Regular'], ['Projetor', 1, 'Bom']] as [$i, $c, $e])
        insert('inventario', ['item' => $i, 'cantidad' => $c, 'ubicacion' => 'Templo', 'estado' => $e, 'valor' => null, 'notas' => '']);
    insert('acciones_filantropicas', ['fecha' => date('Y-m-d', strtotime('-1 month')), 'titulo' => 'Coleta de material escolar', 'beneficiario' => 'Escola rural', 'monto' => 60000, 'descripcion' => '']);
    insert('admisiones', ['apellido' => 'Pereyra', 'nombres' => 'Damián', 'dni' => '', 'nacimiento' => '1990-04-02', 'profesion' => 'Designer', 'email' => '', 'telefono' => '', 'padrino_id' => $hs[3]['id'], 'estado' => 'entrevistas', 'fecha_solicitud' => date('Y-m-d', strtotime('-1 month')), 'notas' => '']);
    insert('correspondencia', ['fecha' => date('Y-m-d', strtotime('-1 week')), 'sentido' => 'entrada', 'tipo' => 'Circular', 'asunto' => 'Calendário de Assembleias', 'remitente_destino' => 'Grande Secretaria', 'estado' => 'pendiente', 'notas' => '']);
    $el = insert('elecciones', ['titulo' => 'Renovação da oficialidade ' . (date('Y') + 1), 'fecha' => date('Y-m-d', strtotime('+3 weeks')), 'estado' => 'abierta', 'descripcion' => 'Eleição anual das dignidades.']);
    foreach ([[1, 0], [1, 1], [6, 5], [6, 8]] as [$c, $h]) insert('eleccion_candidatos', ['eleccion_id' => $el, 'cargo_id' => $c, 'hermano_id' => $hs[$h]['id']]);
}
