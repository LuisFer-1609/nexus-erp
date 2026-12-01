# Proceso de liberación — NexusERP

## 1. Versionado

Usamos versionado semántico `MAYOR.MENOR.PARCHE` con etiquetas `vX.Y.Z` en `main`.

| Parte  | Cuándo sube                                 |
| ------ | ------------------------------------------- |
| MAYOR  | Cambios incompatibles (datos, API o flujos) |
| MENOR  | Funciones nuevas compatibles                |
| PARCHE | Correcciones                                |

| Etiqueta | Contenido                                                    |
| -------- | ------------------------------------------------------------ |
| `v1.0.0` | Primera versión en producción (`b42237c`)                    |
| `v1.0.1` | Correcciones de pruebas, migraciones y vistas; documentación |

## 2. Flujo de ramas

1. Cada cambio sale de una rama `SPxx-Descripcion`.
2. Pull request hacia `development`.
3. Pull request de `development` a `main`.
4. La etiqueta se crea sobre `main` después del merge.

## 3. Checklist de release

### Antes

- [ ] `composer ci:check` en verde en GitHub Actions.
- [ ] Suite con MySQL en verde (las pruebas que requieren MySQL se omiten en SQLite).
- [ ] `CHANGELOG.md` actualizado con la versión y la fecha.
- [ ] Migraciones nuevas revisadas y con `down()`.
- [ ] Variables de entorno nuevas anotadas en `.env.example`.
- [ ] Pull request revisado e integrado a `main`.

### Publicar

```bash
git switch main && git pull --ff-only
git tag -a v1.0.1 -m "NexusERP 1.0.1"
git push origin v1.0.1
```

### Después

- [ ] Respaldo de la base hecho antes del despliegue.
- [ ] `https://nexus.exoasistent.com/login` responde 200.
- [ ] Se puede iniciar sesión y abrir Dashboard, Checadas, Empleados, Pre-nómina y Asistente.
- [ ] Sin errores nuevos en `storage/logs`.
- [ ] El sitio de Exo, en el mismo servidor, sigue respondiendo.

## 4. Estrategia de despliegue

Despliegue directo sobre un solo servidor (Rocky Linux), en `/home/sharon/nexus-erp`, siguiendo `main`. Hay una interrupción breve al reiniciar los servicios. No existe un ambiente de staging.

Los comandos del proyecto se ejecutan como el usuario `sharon`:

```bash
# 1. Respaldo de la base (obligatorio)
mysqldump --single-transaction nexus_erp > ~/respaldo-nexus-$(date +%F-%H%M).sql

# 2. Anotar la versión actual, para poder volver
cd /home/sharon/nexus-erp
git rev-parse --short HEAD

# 3. Actualizar
git pull --ff-only origin main
php85 $(command -v composer) install --no-dev --optimize-autoloader --no-scripts
export PATH=/home/sharon/.local/node-v26.13.1/bin:$PATH
npm ci && npm run build
php85 artisan migrate --force
php85 artisan config:cache
```

Después, como `root`:

```bash
chcon -R -t httpd_sys_content_t /home/sharon/nexus-erp/public/build
systemctl restart nexus-php-fpm nexus-whatsapp
```

## 5. Plan de rollback

**Cuándo:** el sitio no responde, no se puede iniciar sesión, hay errores en un flujo principal o datos incorrectos.

**Código**, como `sharon`:

```bash
cd /home/sharon/nexus-erp
git switch --detach v1.0.0   # o la versión anterior anotada
php85 $(command -v composer) install --no-dev --optimize-autoloader --no-scripts
export PATH=/home/sharon/.local/node-v26.13.1/bin:$PATH
npm ci && npm run build
php85 artisan config:cache
```

Repetir los comandos de `root` de la sección anterior y las verificaciones.

**Base de datos:** solo si la versión retirada ejecutó migraciones. Restaurar el respaldo del paso 1 (se pierde lo capturado después del respaldo):

```bash
mysql nexus_erp < ~/respaldo-nexus-AAAA-MM-DD-HHMM.sql
```

**Volver a la rama** cuando exista la corrección: `git switch main && git pull --ff-only origin main`.

**Registro:** anotar fecha, versión retirada, motivo y responsable.

## 6. Responsables

Quien lidera el equipo aprueba la liberación; quien despliega ejecuta el checklist y decide el rollback si falla una verificación.
