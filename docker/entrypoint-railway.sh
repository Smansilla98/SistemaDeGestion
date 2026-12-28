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
fi

php-fpm -D
exec nginx -g "daemon off;"
