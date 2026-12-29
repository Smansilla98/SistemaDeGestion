#!/bin/sh
set -e
cd /var/www/html

# Assets del front (Vite: CSS, JS y la fuente Lato) → public/build.
# Si hay npm, siempre se compila: npm ci && npm run build.
# Sin npm (imagen de producción), se usan los assets que ya compiló la etapa «vite» del Dockerfile.
echo "=== Assets: npm ci && npm run build ==="
if command -v npm >/dev/null 2>&1 && [ -f package-lock.json ]; then
    if npm ci --no-audit --no-fund && npm run build; then
        echo "✓ Assets compilados"
    elif [ -f public/build/manifest.json ]; then
        echo "⚠️  Falló la compilación: sigo con los assets que ya estaban en public/build."
    else
        echo "✗ Falló la compilación y no hay public/build/manifest.json: las páginas no van a tener estilos."
    fi
elif [ -f public/build/manifest.json ]; then
    echo "✓ Sin npm en este contenedor: uso los assets ya compilados en la imagen."
else
    echo "✗ Falta public/build/manifest.json y no hay npm para compilarlo (correr: npm ci && npm run build)."
fi

PORT="${PORT:-8080}"
# Los registros van a la consola de Railway (en disco se pierden en cada deploy).
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export LOG_LEVEL="${LOG_LEVEL:-warning}"
sed "s/__PORT__/${PORT}/" /opt/railway-nginx.conf > /etc/nginx/conf.d/default.conf

if [ -f artisan ]; then
    echo "=== Esperando base de datos ==="
    DB_READY=0
    for i in $(seq 1 30); do
        if php -r "
            try {
                new PDO(
                    'mysql:host='.(getenv('DB_HOST') ?: '127.0.0.1').
                    ';port='.(getenv('DB_PORT') ?: '3306').
                    ';dbname='.(getenv('DB_DATABASE') ?: ''),
                    getenv('DB_USERNAME') ?: 'root',
                    getenv('DB_PASSWORD') ?: '',
                    [PDO::ATTR_TIMEOUT => 2]
                );
                exit(0);
            } catch (Exception \$e) {
                exit(1);
            }
        " 2>/dev/null; then
            echo "✓ Base de datos disponible"
            DB_READY=1
            break
        fi
        echo "Intento $i/30..."
        sleep 2
    done

    if [ "$DB_READY" -ne 1 ]; then
        echo "✗ La base de datos no estuvo disponible después de 30 intentos."
        exit 1
    fi

    echo "=== Ejecutando migraciones ==="
    php artisan migrate --force --no-interaction

    # >>> CONTEO INICIAL TEMPORAL. Quitar este bloque después de la ejecución. >>>
    # Se activa solo con CONTEO_INICIAL_RESTAURANTE=<id>. --una-vez evita que se repita en reinicios.
    # Valida y simula primero (queda en los logs); luego aplica planilla + recetas de pedido.
    if [ -n "${CONTEO_INICIAL_RESTAURANTE:-}" ]; then
        echo "=== CONTEO INICIAL (restaurante ${CONTEO_INICIAL_RESTAURANTE}) ==="
        php artisan stock:conteo-inicial "${CONTEO_INICIAL_RESTAURANTE}" --archivo=database/data/conteo-inicial-conurbania.json || {
            echo "✗ La simulación del conteo inicial falló. No se aplicó nada."
        }
        php artisan stock:conteo-inicial "${CONTEO_INICIAL_RESTAURANTE}" --archivo=database/data/conteo-inicial-conurbania.json --ejecutar --una-vez || {
            echo "✗ El conteo inicial falló (revisar los logs)."
        }
    fi
    # <<< FIN CONTEO INICIAL TEMPORAL <<<

    php artisan config:cache || true
    php artisan route:cache || true
    php artisan view:cache || true

    # Lo pendiente de hace más de una hora no se envía: queda detallado acá y apartado en failed_jobs.
    if [ "${QUEUE_WORKER_ENABLED:-1}" = "1" ]; then
        echo "=== Cola: revisando lo pendiente ==="
        if php artisan cola:apartar-viejos --no-interaction; then
            COLA_REVISADA=1
        else
            echo "✗ No se pudo revisar la cola: no se arranca, para no mandar avisos viejos."
        fi
    fi

    # Lo que artisan creó como root (logs, cachés) tiene que poder escribirlo php-fpm.
    chown -R www-data:www-data storage bootstrap/cache

    # Cola: campana y avisos en la app (sin «printing»: la impresión de comandas sigue como estaba).
    # Scheduler: backup diario, recordatorios, clases y formularios. Con más de una réplica, dejarlo en una sola.
    # Se apagan con QUEUE_WORKER_ENABLED=0 y SCHEDULER_ENABLED=0.
    if [ "${COLA_REVISADA:-0}" = "1" ]; then
        echo "=== Iniciando queue worker ==="
        su www-data -s /bin/sh -c "while true; do php artisan queue:work --queue=default --sleep=1 --tries=3 --timeout=60 --max-time=3600; sleep 1; done" &
    fi
    if [ "${SCHEDULER_ENABLED:-1}" = "1" ]; then
        echo "=== Iniciando scheduler ==="
        su www-data -s /bin/sh -c "while true; do php artisan schedule:work; echo 'El scheduler se cortó: se reinicia.'; sleep 5; done" &
    fi
fi

# Procesos PHP simultáneos (el default de la imagen es 5: se satura con la cocina y el salón consultando).
FPM_MAX="${PHP_FPM_MAX_CHILDREN:-15}"
cat > /usr/local/etc/php-fpm.d/zz-conurbania.conf <<FIN_CONF
[www]
pm = dynamic
pm.max_children = ${FPM_MAX}
pm.start_servers = 3
pm.min_spare_servers = 2
pm.max_spare_servers = 5
pm.max_requests = 500
FIN_CONF

php-fpm -F &
FPM_PID=$!
nginx -g "daemon off;" &
NGINX_PID=$!

# Apagado ordenado cuando Railway reemplaza el contenedor.
trap 'kill -QUIT "$NGINX_PID" "$FPM_PID" 2>/dev/null; wait "$NGINX_PID" "$FPM_PID"; exit 0' TERM INT

# Si uno de los dos se cae, el sitio queda respondiendo errores: se sale con error para que Railway reinicie.
while kill -0 "$FPM_PID" 2>/dev/null && kill -0 "$NGINX_PID" 2>/dev/null; do
    sleep 5 &
    wait $! || true
done
echo "✗ Se detuvo PHP-FPM o nginx: se reinicia el contenedor."
exit 1
