quiero hacer una interfaz grafica para esta consulta sql:

SELECT 
    p.id,
    p.centro,
	l.cadena,
    p.sensor,
    p.logica,
    p.estado,
    p.descripcion,
    p.activo,
    p.ninc,
    p.modificacion,

    TIMESTAMPDIFF(DAY, p.modificacion, NOW()) AS dias_activado,
    MOD(TIMESTAMPDIFF(HOUR, p.modificacion, NOW()), 24) AS horas_activado,
    MOD(TIMESTAMPDIFF(MINUTE, p.modificacion, NOW()), 60) AS minutos_activado,

    CONCAT(
        TIMESTAMPDIFF(DAY, p.modificacion, NOW()), ' días, ',
        MOD(TIMESTAMPDIFF(HOUR, p.modificacion, NOW()), 24), ' horas, ',
        MOD(TIMESTAMPDIFF(MINUTE, p.modificacion, NOW()), 60), ' minutos'
    ) AS tiempo_activado

FROM plc p
INNER JOIN plc_centros c 
    ON c.centro = p.centro
INNER JOIN locales l ON l.codigo = p.centro

WHERE p.activo = 1
  AND c.activo = 1
  AND (
        (p.logica = 0 AND p.estado = 1)
        OR
        (p.logica = 1 AND p.estado = 0)
      )
  AND p.modificacion < DATE_SUB(NOW(), INTERVAL 2 DAY) ORDER BY centro ASC, sensor ASC;

el stack tecnologico es el de siempre en sige 21, PHP bootstrap y Jquery, las consultas las haremos usando mysql de php, que esta enmascarando realmente a una funcion mysqli puedes revisar los archivos d econexxion en ../../connections/sagarbe.php y php_update.php en ese mismo dir.

Crea una pagina principal de login, para acceder a esa info. En este paso usa como usuario y contraseña ramiro/2001