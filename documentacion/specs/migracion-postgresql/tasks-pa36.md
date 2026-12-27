# DOC-39, PA-36 «Dependencias por seguridad»: tareas

Plan: [plan-pa36.md](plan-pa36.md). Spec: [spec.md](spec.md) v0.21, PA-36. Prefijo `DEP`. Se trabaja
**solo** en `C:\laragon\www\Repository_Medellin_pa36` (rama `feature/doc39-pa36-dependencias`), que
crea la sesión principal (plan §1). Ningún agente hace commit ni push. No hay tareas de frontend.

| Tarea | Qué | CA | Quién | Depende de | Estado |
|---|---|---|---|---|---|
| DEP-01 | **Inventario, solo lectura:** `composer audit` (paquete, versión, aviso, severidad, versión que lo arregla), `composer outdated --minor-only` y `composer outdated --major-only` (dato), `composer why` de los indirectos con aviso. Guarda una copia del `composer.lock` de partida fuera del repositorio. `npm audit` como dato. Llena «Inventario» | PA-36 | backend | Carpeta creada | Hecha |
| DEP-02 | **Actualizar** (plan §2): los paquetes con aviso y Laravel 12.x, en seco primero; `composer.json` sin cambios; ninguna versión mayor. Leer las notas de versión de lo que suba. Si un paquete pide cambiar código, detenerse en ese paquete | PA-36 | backend | DEP-01 | Hecha (Filament detenido en 5.10.3; sube en DEP-07) |
| DEP-03 | **Comprobar y anotar:** tabla de versiones antes y después, `composer audit`, «Avisos que quedan» con su razón, `npm ci && npm run build`, `git status` (plan §3) y suite SQLite. Llena lo de abajo | PA-36 | backend | DEP-02 | Hecha |
| DEP-04 | **Las tres suites completas**, una tras otra, y Pint (plan §5) | PA-36 | sesión principal | DEP-03 | **Hecha** (2026-12-26), sobre una copia fija con el `composer.lock` de DEP-03 (Filament en 5.10.3): SQLite 1514 pruebas, 0 fallas, 26 omitidas (258 s); MariaDB 10.11 1514, 0, 9 (768 s); PostgreSQL 18 1514, 0, 1 (802 s). Pint: la 1.33.0 y la 1.30.4 marcan los mismos 99 archivos con las mismas reglas en todo el repositorio (deuda previa, no de PA-36); PA-36 no cambia ningún archivo PHP |
| DEP-05 | **Revisión** (plan §5, punto 3) | PA-36 | qa | DEP-04 | **Hecha** (2026-12-26): lista; corregida la frase sobre el bloqueo de Composer al resolver. Para José: de los 5 avisos altos de Filament, 2 son de `RichEditor` (no se usa) y 3 son un mismo fallo (GHSA-qvqf-qc49-v7f8, autorización de acciones montadas) contado en `actions`, `schemas` y `tables`, que puede tocar las acciones de `app/Livewire`. Probar a mano tras desplegar en pruebas: ingreso por Authentik (sube Guzzle), carga por Excel (`openspout`), «recordarme» del superadministrador y un enlace firmado emitido antes; recargar las páginas abiertas (Livewire) |
| DEP-06 | **Commit local**, sin push; `composer audit` se repite antes del PR | PA-36 | sesión principal | DEP-05 | **Hecha** (2026-12-26): commit local en `feature/doc39-pa36-dependencias`, sin push |
| DEP-07 | **Subir Filament** (plan, «Decisión de José»): en `test_doc26_ca14_motivo_que_llega_como_arreglo_no_da_error_del_servidor`, y en ninguna otra prueba, esperar el error en `data.motivo`; subir los 8 paquetes de Filament de 5.10.3 a 5.12.7, nombrados y con la versión exacta, primero en seco y con `--minimal-changes`; `composer.json` sin cambios y ninguna versión mayor. `composer audit` sin altos ni críticos; lo que quede, en «Avisos que quedan» con su razón. Tabla de versiones antes (`f237551`) y después. `npm run build`, `git status` y suite SQLite. Actualiza «Avisos que quedan» y «Paquetes detenidos». **Detenerse y escribirlo** si Composer quisiera cambiar algo fuera de Filament y sus dependencias, o si falla otra prueba | PA-36, DOC-26 CA-14 | backend | DEP-06 | **Hecha** (2026-12-27): Filament 5.12.7, `composer audit` sin avisos, suite SQLite sin fallas |
| DEP-08 | **Las tres suites completas**, una tras otra, y Pint (plan §5) | PA-36 | sesión principal | DEP-07 | **Hecha** (2026-12-27): suites completas sobre una copia fija, una tras otra: SQLite 1514 pruebas, 0 fallas, 26 omitidas (423 s); MariaDB 1514, 0, 9 (1180 s); PostgreSQL 1514, 0, 1 (1017 s). Pint 1.33.0: los mismos 99 archivos y reglas que en DEP-04, ninguno nuevo |
| DEP-09 | **Revisión** (plan §5, punto 3, y «Decisión de José»): además, las notas de versión de Filament 5.11.0 a 5.12.7 sobre las acciones de `app/Livewire` | PA-36, DOC-26 CA-14 | qa | DEP-08 | **Hecha** (2026-12-27): lista. El lock solo cambia los 8 paquetes de Filament; `composer audit --locked` sin avisos; la prueba falla con 5.10.3 y pasa con 5.12.7; ninguna acción de la aplicación queda permitida de más; mejora: una petición armada a mano a `mountAction` en Estadías ya no da 500. Corregidos después: dos frases del análisis de `main` (arquitecto) y la tabla histórica de avisos (backend). Observación para José: con 5.12.7, si una acción deja de estar disponible mientras está abierta (dos personas con el mismo egreso), la ventana se cierra sin aviso; candidato |
| DEP-10 | **Commit local**, sin push; `composer audit` se repite antes del PR | PA-36 | sesión principal | DEP-09 | **Hecha** (2026-12-27): commit local, sin push |

**Si MariaDB o PostgreSQL fallan en DEP-04** (o SQLite, o Pint por la actualización), vuelve a
`backend`, que devuelve o ajusta ese paquete y lo anota abajo; después se repiten las tres suites.
La sesión principal no lo corrige. Lo mismo vale para DEP-08, con una diferencia: Filament no se
devuelve sin decisión de José; `backend` se detiene y lo escribe.

## Inventario (DEP-01)

Hecho el 2026-12-26 sobre el `composer.lock` de partida (SHA-256 `e43d42d4…1c590fe1`; copia fuera del
repositorio, en `…\scratchpad\pa36-composer.lock.inicio`). No se actualizó ni se instaló nada.

### `composer audit`

**139 avisos en 28 paquetes: 0 críticos, 30 altos, 84 medios, 25 bajos.** Ningún paquete abandonado.

Composer no trae la severidad de los 15 avisos de Filament. Se consultó en los avisos del repositorio
de Filament en GitHub: 5 son altos (3 identificadores) y 10 medios. Sin eso, el informe dice 25 altos,
74 medios, 25 bajos y 15 sin severidad.

### Por paquete

Todos se arreglan **dentro de la versión mayor** que permite `composer.json`, sin cambiarlo. «Queda en»
es la versión que resuelve el `--dry-run`.

| Paquete | Instalada | Tipo | Altos | Medios | Bajos | Queda en |
|---|---|---|---|---|---|---|
| `filament/actions` | 5.10.3 | directo | 1 | 4 | 0 | 5.12.7 |
| `filament/forms` | 5.10.3 | directo | 2 | 3 | 0 | 5.12.7 |
| `filament/notifications` | 5.10.3 | directo | 0 | 1 | 0 | 5.12.7 |
| `filament/schemas` | 5.10.3 | indirecto (forms) | 1 | 0 | 0 | 5.12.7 |
| `filament/support` | 5.10.3 | indirecto (todos los de Filament) | 0 | 1 | 0 | 5.12.7 |
| `filament/tables` | 5.10.3 | directo | 1 | 1 | 0 | 5.12.7 |
| `guzzlehttp/guzzle` | 7.15.5 | indirecto (framework, socialite) | 1 | 2 | 3 | 7.19.2 |
| `guzzlehttp/psr7` | 2.13.1 | indirecto (guzzle) | 0 | 1 | 0 | 2.13.9 |
| `kirschbaum-development/eloquent-power-joins` | 4.3.5 | indirecto (filament/support) | 1 | 0 | 0 | 4.4.1 |
| `laravel/framework` | 12.68.0 | directo | 2 | 24 | 4 | 12.78.0 |
| `laravel/pint` | 1.30.4 | directo, desarrollo | 0 | 1 | 0 | 1.33.0 |
| `league/commonmark` | 2.10.0 | indirecto (framework) | 1 | 4 | 1 | 2.11.5 |
| `league/csv` | 9.28.0 | indirecto (filament/actions) | 0 | 1 | 0 | 9.31.1 |
| `livewire/livewire` | 4.4.8 | indirecto (filament/support) | 0 | 1 | 0 | 4.4.13 |
| `masterminds/html5` | 2.11.0 | indirecto (symfony/html-sanitizer) | 0 | 2 | 0 | 2.13.0 |
| `nesbot/carbon` | 3.13.2 | indirecto (framework) | 0 | 3 | 1 | 3.17.0 |
| `nette/php-generator` | 4.2.2 | indirecto (filament/support) | 0 | 1 | 0 | 4.2.5 |
| `openspout/openspout` | 4.32.0 | indirecto (filament/actions) | 1 | 0 | 0 | 4.33.1 |
| `phpseclib/phpseclib` | 4.0.1 | indirecto (socialite) | 7 | 8 | 2 | 4.0.5 |
| `symfony/error-handler` | 7.4.17 | indirecto (framework, http-kernel) | 0 | 1 | 0 | 7.4.27 |
| `symfony/html-sanitizer` | 7.4.20 | indirecto (filament/support) | 1 | 2 | 6 | 7.4.27 |
| `symfony/http-foundation` | 7.4.17 | indirecto (framework, http-kernel) | 4 | 8 | 2 | 7.4.27 |
| `symfony/http-kernel` | 7.4.17 | indirecto (framework, livewire) | 2 | 5 | 1 | 7.4.27 |
| `symfony/mailer` | 7.4.17 | indirecto (framework) | 0 | 3 | 1 | 7.4.27 |
| `symfony/mime` | 7.4.17 | indirecto (framework, mailer) | 3 | 2 | 1 | 7.4.27 |
| `symfony/routing` | 7.4.17 | indirecto (framework) | 0 | 5 | 1 | 7.4.27 |
| `symfony/yaml` | 7.4.17 | indirecto (laravel/sail), desarrollo | 2 | 0 | 0 | 7.4.27 |
| `vlucas/phpdotenv` | 5.7.0 | indirecto (framework) | 0 | 0 | 2 | 5.8.1 |

### Por aviso

«La arregla» es la primera versión que sale del rango afectado; `>x` quiere decir posterior a `x`.

| Paquete | Severidad | La arregla | Avisos |
|---|---|---|---|
| `filament/actions` | **Alta** | 5.12.1 | PKSA-tpx2-95gx-cb2w (GHSA-qvqf-qc49-v7f8, severidad de GitHub) |
| `filament/actions` | Media | 5.12.0 | PKSA-1pqh-tc6v-njnt (GHSA-hg8c-74fp-56wv, severidad de GitHub), PKSA-r75t-g5cb-68p7 (GHSA-48v4-qfrc-cp5m, severidad de GitHub) |
| `filament/actions` | Media | 5.12.1 | PKSA-jqyf-y4dp-yn1w (GHSA-qv43-q4qj-j3gv, severidad de GitHub), PKSA-mbjx-ngff-qg4s (GHSA-fmr3-x9wj-2j25, severidad de GitHub) |
| `filament/forms` | **Alta** | 5.12.0 | PKSA-2w2n-n82j-hmx2 (GHSA-3mm4-j4v5-px8p, severidad de GitHub) |
| `filament/forms` | **Alta** | 5.12.1 | PKSA-7wxf-hrmk-xkm8 (GHSA-j9c5-cjrv-grm4, severidad de GitHub) |
| `filament/forms` | Media | 5.12.0 | PKSA-td9n-qp6m-qm98 (GHSA-p7xm-2qqv-j6pp, severidad de GitHub) |
| `filament/forms` | Media | 5.12.1 | PKSA-4k7r-snr5-8hd7 (GHSA-qv43-q4qj-j3gv, severidad de GitHub), PKSA-x99b-t2jn-wjv2 (GHSA-h942-2fcp-6xcf, severidad de GitHub) |
| `filament/notifications` | Media | 5.12.1 | PKSA-8gdx-rksd-rnc6 (GHSA-qx7h-xx2w-hx75, severidad de GitHub) |
| `filament/schemas` | **Alta** | 5.12.1 | PKSA-np4m-hwxw-9pty (GHSA-qvqf-qc49-v7f8, severidad de GitHub) |
| `filament/support` | Media | 5.12.1 | PKSA-cpw3-q519-4vhp (GHSA-fr8x-76r5-v8vj, severidad de GitHub) |
| `filament/tables` | **Alta** | 5.12.1 | PKSA-xr2x-4r3c-vyzp (GHSA-qvqf-qc49-v7f8, severidad de GitHub) |
| `filament/tables` | Media | 5.12.1 | PKSA-c22q-2jy3-vw17 (GHSA-qv43-q4qj-j3gv, severidad de GitHub) |
| `guzzlehttp/guzzle` | **Alta** | 7.19.1 | PKSA-m2sm-vwsc-j9wy |
| `guzzlehttp/guzzle` | Media | 7.16.3 | PKSA-ts7w-qjfc-3p2g |
| `guzzlehttp/guzzle` | Media | 7.16.5 | PKSA-3rbx-zm6m-g9fw |
| `guzzlehttp/guzzle` | Baja | 7.16.3 | PKSA-w3q2-571g-f8mk |
| `guzzlehttp/guzzle` | Baja | 7.17.1 | PKSA-qbjw-g7cw-56zd |
| `guzzlehttp/guzzle` | Baja | 7.17.4 | PKSA-3vmw-783p-b41f |
| `guzzlehttp/psr7` | Media | 2.13.4 | PKSA-hrz5-55gq-w5ft |
| `kirschbaum-development/eloquent-power-joins` | **Alta** | 4.4.1 | PKSA-tkkk-wfhx-zrgy |
| `laravel/framework` | **Alta** | 12.74.0 | PKSA-7567-ypy7-f3yn, PKSA-273f-gxck-7gpy |
| `laravel/framework` | Media | 12.72.0 | PKSA-ttj4-387d-f4dg, PKSA-z7tc-rpn4-1cc2, PKSA-6gnv-zb3x-x4nv, PKSA-xggw-63vc-6cjz |
| `laravel/framework` | Media | 12.73.0 | PKSA-ckqv-7yzv-gvdp, PKSA-sr9t-nhyt-2gqs, PKSA-16fm-tg19-kz9f, PKSA-4zx3-v5y3-4kd2, PKSA-c3qv-pyjx-rn63, PKSA-zqv1-wb2k-m778, PKSA-nrwf-drgv-dtyn, PKSA-3x2y-3rbt-8qtd, PKSA-2jm5-zg8t-gmsk, PKSA-qvhs-ry2j-51w5, PKSA-nbbk-znnv-3y2b |
| `laravel/framework` | Media | 12.75.0 | PKSA-8xww-thk8-8pd2, PKSA-72qz-99bg-gc1h, PKSA-9k58-88tz-n56v |
| `laravel/framework` | Media | 12.76.0 | PKSA-3hwq-8887-7jyg, PKSA-5dj2-fd25-jhbd, PKSA-wc5q-4dzj-9kcd, PKSA-xdzw-wz88-g4fr, PKSA-h3t8-9js4-fnmt |
| `laravel/framework` | Media | 12.77.0 | PKSA-t3j2-z489-s8s7 |
| `laravel/framework` | Baja | 12.69.0 | PKSA-d5tc-s1qs-h781 |
| `laravel/framework` | Baja | 12.71.0 | PKSA-yxbx-3c9s-cjt9 |
| `laravel/framework` | Baja | 12.73.0 | PKSA-zz6c-99qn-3hnd |
| `laravel/framework` | Baja | 12.74.0 | PKSA-831d-m9yh-dqkh |
| `laravel/pint` | Media | 1.30.7 | PKSA-dsy9-9bhh-pkx6 |
| `league/commonmark` | **Alta** | >2.10.1 | PKSA-m4t9-vsgq-8khn |
| `league/commonmark` | Media | >2.10.1 | PKSA-m2dq-1fhr-29b1 |
| `league/commonmark` | Media | >2.10.8 | PKSA-2bmm-q557-5vc9 |
| `league/commonmark` | Media | 2.10.8 | PKSA-r8hh-2rbv-9n38 |
| `league/commonmark` | Media | 2.11.1 | PKSA-pfdn-kcbw-n4m7 |
| `league/commonmark` | Baja | 2.10.8 | PKSA-m1cp-gj4q-vmzp |
| `league/csv` | Media | 9.28.1 | PKSA-kwst-yd6p-pksp |
| `livewire/livewire` | Media | 4.4.9 | PKSA-bgcc-gf18-7tnb |
| `masterminds/html5` | Media | >2.11.0 | PKSA-cnsr-z4mf-dxg5, PKSA-hwqc-tm2g-7g35 |
| `nesbot/carbon` | Media | >3.15.1 | PKSA-f7y1-63y2-26n7, PKSA-4m8w-st5d-6d84 |
| `nesbot/carbon` | Media | 3.17.0 | PKSA-b3p7-s4gx-q5h5 |
| `nesbot/carbon` | Baja | 3.17.0 | PKSA-nd2j-dhbc-377c |
| `nette/php-generator` | Media | 4.2.5 | PKSA-255c-td5d-vgjc |
| `openspout/openspout` | **Alta** | >4.33.0 | PKSA-fzw3-cjhk-3239 |
| `phpseclib/phpseclib` | **Alta** | >4.0.3 | PKSA-pk8b-hbrx-nn4d, PKSA-5x6q-bzm1-kg3t |
| `phpseclib/phpseclib` | **Alta** | >4.0.4 | PKSA-72qk-dz7d-qj3y, PKSA-n28x-2d63-y9w8, PKSA-wjtf-vg87-7581, PKSA-snpr-wbmx-3qps |
| `phpseclib/phpseclib` | **Alta** | 4.0.3 | PKSA-h7cz-q7zq-mdkt |
| `phpseclib/phpseclib` | Media | >4.0.3 | PKSA-6mz8-zz6m-8jbg |
| `phpseclib/phpseclib` | Media | >4.0.4 | PKSA-xyp7-8jsb-snn4, PKSA-jvzs-t8fx-6k9q, PKSA-z6mm-tqxt-mynd, PKSA-tkst-59hc-x22x, PKSA-ykkn-3xkm-sk2t, PKSA-s4gf-fjby-xh2x, PKSA-xks1-43v4-4r48 |
| `phpseclib/phpseclib` | Baja | >4.0.4 | PKSA-83q9-qkgb-gvjx, PKSA-2s18-zh62-vrhg |
| `symfony/error-handler` | Media | 7.4.27 | PKSA-821p-g4wv-7qvd |
| `symfony/html-sanitizer` | **Alta** | 7.4.27 | PKSA-1538-2yvd-px25 |
| `symfony/html-sanitizer` | Media | 7.4.23 | PKSA-4z5q-y2w8-bwqq |
| `symfony/html-sanitizer` | Media | 7.4.24 | PKSA-8dv1-1nwm-344v |
| `symfony/html-sanitizer` | Baja | 7.4.23 | PKSA-wwnc-rwy3-v11m, PKSA-n87g-t5cn-m1yq |
| `symfony/html-sanitizer` | Baja | 7.4.26 | PKSA-6wck-2spn-bk3m |
| `symfony/html-sanitizer` | Baja | 7.4.27 | PKSA-tmgs-5bp6-4x4f, PKSA-8y6q-tmy6-ycgv, PKSA-52pp-nf3f-pbzc |
| `symfony/http-foundation` | **Alta** | 7.4.19 | PKSA-xmwy-rmx5-m7h4 |
| `symfony/http-foundation` | **Alta** | 7.4.27 | PKSA-8c2p-bf47-97n3, PKSA-zpmq-mjc2-6kzv, PKSA-pvfq-js7f-y1vd |
| `symfony/http-foundation` | Media | 7.4.23 | PKSA-nxjs-s6hn-vb6m, PKSA-7b9s-mkdg-qfhs, PKSA-qgp8-6q73-5w6n, PKSA-24ph-xkrh-y79j |
| `symfony/http-foundation` | Media | 7.4.27 | PKSA-8swz-ssf5-k5gj, PKSA-9324-b785-svmw, PKSA-n8ny-bp75-h811, PKSA-mz8x-xq3c-5zzg |
| `symfony/http-foundation` | Baja | 7.4.23 | PKSA-mfk7-7n9q-vfyt |
| `symfony/http-foundation` | Baja | 7.4.27 | PKSA-1yx7-9v6p-cqt6 |
| `symfony/http-kernel` | **Alta** | 7.4.24 | PKSA-k1tg-4k6j-w4xf |
| `symfony/http-kernel` | **Alta** | 7.4.27 | PKSA-496j-r5k5-v5rj |
| `symfony/http-kernel` | Media | 7.4.27 | PKSA-thh1-j7h2-5qrt, PKSA-26wt-g5xn-x985, PKSA-jdkn-5s14-sggj, PKSA-82fk-r9k2-m2dx, PKSA-1mg7-jt5s-rp42 |
| `symfony/http-kernel` | Baja | 7.4.23 | PKSA-3gxv-7xhq-mgmz |
| `symfony/mailer` | Media | 7.4.24 | PKSA-vqxj-j8fm-1q3k, PKSA-9r8k-3vgs-8f3v |
| `symfony/mailer` | Media | 7.4.27 | PKSA-79z7-fk71-yjw2 |
| `symfony/mailer` | Baja | 7.4.27 | PKSA-mzwg-8xqj-5r9c |
| `symfony/mime` | **Alta** | 7.4.27 | PKSA-1ppf-wnsj-s4hr, PKSA-97vq-1md9-z7p4, PKSA-yccg-mxty-vx8r |
| `symfony/mime` | Media | 7.4.22 | PKSA-wtxr-p26d-nn42 |
| `symfony/mime` | Media | 7.4.27 | PKSA-jdbf-c13g-8q6r |
| `symfony/mime` | Baja | 7.4.27 | PKSA-1kc1-w81y-wqbk |
| `symfony/routing` | Media | 7.4.23 | PKSA-y8c5-1b7f-r1gj |
| `symfony/routing` | Media | 7.4.24 | PKSA-pbtx-4qgh-mmkh, PKSA-2vy6-qchn-f13r |
| `symfony/routing` | Media | 7.4.27 | PKSA-t5qc-gtvd-vkhd, PKSA-8qgr-1ghh-b84r |
| `symfony/routing` | Baja | 7.4.27 | PKSA-4zzt-jcfh-tjrm |
| `symfony/yaml` | **Alta** | 7.4.18 | PKSA-xz3r-9gp4-4m1z |
| `symfony/yaml` | **Alta** | 7.4.23 | PKSA-nktx-f1n1-b4yd |
| `vlucas/phpdotenv` | Baja | 5.8.1 | PKSA-z26z-pvg7-6wn1, PKSA-w814-cy5q-nwjc |

### Cómo actualizar (`--dry-run`, para DEP-02)

**No hace falta `-w` ni `-W`.** Sí hay que nombrar, además de los 28 con aviso, tres sin aviso que
ellos arrastran: `filament/infolists` y `filament/query-builder` (Filament exige la misma versión en
todos sus paquetes) y `guzzlehttp/promises` (Guzzle 7.19 pide `^2.6`). Sin ellos no resuelve.

```bash
composer update filament/actions filament/forms filament/notifications filament/tables filament/schemas filament/support filament/infolists filament/query-builder guzzlehttp/guzzle guzzlehttp/promises guzzlehttp/psr7 kirschbaum-development/eloquent-power-joins laravel/framework laravel/pint league/commonmark league/csv livewire/livewire masterminds/html5 nesbot/carbon nette/php-generator openspout/openspout phpseclib/phpseclib symfony/error-handler symfony/html-sanitizer symfony/http-foundation symfony/http-kernel symfony/mailer symfony/mime symfony/routing symfony/yaml vlucas/phpdotenv --minimal-changes --dry-run
```

Resultado: 31 actualizaciones, 1 instalación nueva (`symfony/polyfill-time` 1.42.0), 0 retiros y
ningún cambio de versión mayor. `laravel/framework` queda en **12.78.0**, la última 12.x, que cumple
el mínimo 12.77.0.

### `composer outdated` (dato)

- `--minor-only`: hay versiones menores o parches para los directos `filament/*` (5.12.7),
  `laravel/framework` (12.78.0), `laravel/pail` (1.3.0), `laravel/pint` (1.33.0), `laravel/sail`
  (1.72.0), `nunomaduro/collision` (8.10.0) y `phpunit/phpunit` (11.5.58), y para muchos indirectos.
  `pail`, `sail`, `collision` y `phpunit` no tienen aviso: no se tocan.
- `--major-only`: directos `laravel/framework` 13.49.0, `laravel/tinker` 3.2.0 y `phpunit/phpunit`
  12.5.51; indirectos, entre otros, `guzzlehttp/guzzle` 8, `openspout/openspout` 5 y `brick/math` 1.
  Ninguno se necesita para los avisos.

### `npm audit` (dato; no es meta, plan §4)

Funciona con `npm audit --package-lock-only`, sin `node_modules`. **6 paquetes: 3 críticos
(`vite`, `shell-quote`, y `concurrently` por `shell-quote`) y 3 altos (`axios`, `follow-redirects`,
`source-map-js`).** Entran por las dependencias de desarrollo (compilación y `composer run dev`). npm
dice que se arreglan con `npm audit fix`; no se corrió. Candidato.

## Actualización (DEP-02)

Hecha el 2026-12-26. La corrida en seco dio lo mismo que en DEP-01. Después se corrió:

```bash
composer update filament/actions filament/forms filament/notifications filament/tables filament/schemas filament/support filament/infolists filament/query-builder guzzlehttp/guzzle guzzlehttp/promises guzzlehttp/psr7 kirschbaum-development/eloquent-power-joins laravel/framework laravel/pint league/commonmark league/csv livewire/livewire masterminds/html5 nesbot/carbon nette/php-generator openspout/openspout phpseclib/phpseclib symfony/error-handler symfony/html-sanitizer symfony/http-foundation symfony/http-kernel symfony/mailer symfony/mime symfony/routing symfony/yaml vlucas/phpdotenv --minimal-changes --no-interaction
```

31 actualizaciones, 1 instalación (`symfony/polyfill-time` 1.42.0), 0 retiros, ninguna versión mayor.
`composer audit`: **sin avisos** (incluidos los de Filament, así que no queda ninguno sin severidad).
`git status`: solo `composer.lock` y este archivo. No se detuvo ningún paquete.

**Requisitos:** no cambia lo que hay que tener en el servidor. `league/csv` y `laravel/pint` (desarrollo)
pasan a pedir PHP 8.3, que es la versión de local y de los servidores; `composer.json` sigue en `^8.2`.
La única extensión nueva en una dependencia es `ext-mbstring` (`masterminds/html5`), que Laravel ya pedía.
`composer check-platform-reqs` pasa en local.

**Notas de versión** (GitHub: Laravel 12.69 a 12.78, Filament 5.11.0 a 5.12.7, Livewire 4.4.9 a 4.4.13;
de Symfony, Guzzle y los demás no se leyeron aparte). Ninguna pide cambiar código. Para mirar en DEP-05:

- **Filament 5.11.0 y 5.12.1:** endurecimiento de acciones y estado (métodos de Livewire restringidos,
  estado del servidor bloqueado, se revalida la disponibilidad de una acción montada, texto validado
  como cadena, recorte de espacios uniforme, restricciones de carga de archivos, permisos de borrado y
  orden en `Repeater` con relación). Toca las tablas y acciones de `app/Livewire`.
- **Laravel:** `exists`/`unique` comparan los `where()` de forma literal (12.73; la aplicación usa `1`,
  `true` e identificadores); correo según RFC 5321 (12.72); URL firmadas más estrictas (12.72, 12.73 y
  12.78; `derivaciones.archivo`, `derivacion.soporte`, `cctv.soporte`); la cookie de «recordarme» se
  comprueba contra la contraseña (12.69 y 12.74).
- **Livewire:** arreglos de seguridad; pide recargar las páginas abiertas después de desplegar.

**Comprobación:** pruebas sueltas en SQLite (`--filter` de cargas, envío público, usuarios, mensajes de
validación, autenticación, componentes, `SeguridadCctv`, `IngresosEgresos`, Excel y soportes): 595
pruebas y 5213 aserciones, sin fallos. Todas salen como *warning* porque no hay `.env`. No es la suite
completa, que va en DEP-03 y DEP-04.

**Después (DEP-03, plan §2):** los ocho paquetes de Filament volvieron a 5.10.3 (ver «Paquetes
detenidos»). Composer 2.10 bloquea las versiones con avisos solo al resolver (`update` o `require`);
`composer install` desde el lock no se ve afectado. Por eso se corrió con `--no-security-blocking`,
que vale solo para esa orden y no cambia `composer.json`:

```bash
composer update filament/actions:5.10.3 filament/forms:5.10.3 filament/notifications:5.10.3 filament/tables:5.10.3 filament/schemas:5.10.3 filament/support:5.10.3 filament/infolists:5.10.3 filament/query-builder:5.10.3 --minimal-changes --no-security-blocking --no-interaction
```

Solo bajaron esos ocho; `livewire` 4.4.13 y los demás quedan arriba y son compatibles. Los ocho quedan
iguales que en el lock de partida (versión, requisitos y `dist`).

## Versiones antes y después (DEP-03)

Estado de `f237551`. La subida de Filament va en la tabla de DEP-07.

Comparación del `composer.lock` de partida con el actual: 23 actualizaciones y 1 instalación, ningún
retiro y ninguna versión mayor. Filament no cambia (5.10.3). `composer.json` y `package-lock.json` sin cambios.

| Paquete | Antes | Después | Tipo |
|---|---|---|---|
| `laravel/framework` | 12.68.0 | 12.78.0 | directo |
| `laravel/pint` | 1.30.4 | 1.33.0 | directo, desarrollo |
| `guzzlehttp/guzzle` | 7.15.5 | 7.19.2 | indirecto |
| `guzzlehttp/promises` | 2.5.3 | 2.6.5 | indirecto |
| `guzzlehttp/psr7` | 2.13.1 | 2.13.9 | indirecto |
| `kirschbaum-development/eloquent-power-joins` | 4.3.5 | 4.4.1 | indirecto |
| `league/commonmark` | 2.10.0 | 2.11.5 | indirecto |
| `league/csv` | 9.28.0 | 9.31.1 | indirecto |
| `livewire/livewire` | 4.4.8 | 4.4.13 | indirecto |
| `masterminds/html5` | 2.11.0 | 2.13.0 | indirecto |
| `nesbot/carbon` | 3.13.2 | 3.17.0 | indirecto |
| `nette/php-generator` | 4.2.2 | 4.2.5 | indirecto |
| `openspout/openspout` | 4.32.0 | 4.33.1 | indirecto |
| `phpseclib/phpseclib` | 4.0.1 | 4.0.5 | indirecto |
| `symfony/error-handler` | 7.4.17 | 7.4.27 | indirecto |
| `symfony/html-sanitizer` | 7.4.20 | 7.4.27 | indirecto |
| `symfony/http-foundation` | 7.4.17 | 7.4.27 | indirecto |
| `symfony/http-kernel` | 7.4.17 | 7.4.27 | indirecto |
| `symfony/mailer` | 7.4.17 | 7.4.27 | indirecto |
| `symfony/mime` | 7.4.17 | 7.4.27 | indirecto |
| `symfony/routing` | 7.4.17 | 7.4.27 | indirecto |
| `vlucas/phpdotenv` | 5.7.0 | 5.8.1 | indirecto |
| `symfony/polyfill-time` | (no estaba) | 1.42.0 | indirecto |
| `symfony/yaml` | 7.4.17 | 7.4.27 | indirecto, desarrollo |

### Comprobaciones

Hechas con Filament ya devuelto a 5.10.3.

- **`composer audit`:** 15 avisos en 6 paquetes, todos de Filament (5 altos y 10 medios; en «Avisos que había antes de DEP-07», abajo). Ningún
  paquete abandonado. Los otros 22 paquetes con aviso de DEP-01 quedaron sin avisos.
- **`npm run build`:** bien (Vite 7.3.6, 87 módulos, con el CSS de Filament 5.10.3). Antes se había
  corrido `npm ci` (89 paquetes); `package-lock.json` no cambió.
- **`npm audit --package-lock-only` (dato):** igual que en DEP-01, 6 paquetes (3 críticos: `vite`,
  `shell-quote`, `concurrently`; 3 altos: `axios`, `follow-redirects`, `source-map-js`). No se corrió
  `npm audit fix`.
- **`git status`:** solo `composer.lock` y este archivo. `composer.json` sin cambios.
- **Prueba de DOC-26 CA-14** (la que fallaba): pasa sola.
- **Suite SQLite** (sin `.env`, `APP_LOCALE=es`, `TEST_TOKEN=dep03b`): 1514 pruebas, 11530 aserciones,
  0 fallas, 26 omitidas, 3 min 13 s.

## Subida de Filament (DEP-07)

Hecha el 2026-12-27 sobre `f237551`. Primero en seco (mismo resultado) y después:

```bash
composer update filament/actions:5.12.7 filament/forms:5.12.7 filament/notifications:5.12.7 filament/tables:5.12.7 filament/schemas:5.12.7 filament/support:5.12.7 filament/infolists:5.12.7 filament/query-builder:5.12.7 --minimal-changes --no-interaction
```

**No hizo falta `--no-security-blocking`.** 8 actualizaciones, 0 instalaciones, 0 retiros. Ningún paquete
fuera de Filament cambia y ninguno cambia de versión mayor. `composer.json` y `package-lock.json` sin cambios.

| Paquete | Antes (`f237551`) | Después | Tipo |
|---|---|---|---|
| `filament/actions` | 5.10.3 | 5.12.7 | directo |
| `filament/forms` | 5.10.3 | 5.12.7 | directo |
| `filament/notifications` | 5.10.3 | 5.12.7 | directo |
| `filament/tables` | 5.10.3 | 5.12.7 | directo |
| `filament/infolists` | 5.10.3 | 5.12.7 | indirecto |
| `filament/query-builder` | 5.10.3 | 5.12.7 | indirecto |
| `filament/schemas` | 5.10.3 | 5.12.7 | indirecto |
| `filament/support` | 5.10.3 | 5.12.7 | indirecto |

**Requisitos:** `filament/support` pide ahora `livewire/livewire` ^4.4.9, `symfony/html-sanitizer` ^7.4.24
y `league/flysystem` ^3.0; `filament/forms`, `ueberdosis/tiptap-php` ^2.2.1. Lo instalado ya los cumple.
`composer check-platform-reqs` pasa en local.

**Prueba ajustada** (la única): `test_doc26_ca14_motivo_que_llega_como_arreglo_no_da_error_del_servidor`
cambia `assertHasNoErrors()` por `assertOk()->assertHasErrors(['data.motivo'])`.

### Comprobaciones

- **`composer audit`:** antes, 15 avisos en 6 paquetes (5 altos y 10 medios); después, **ninguno**.
- **`npm run build`:** bien (Vite 7.3.6, 87 módulos, con el CSS de Filament 5.12.7).
- **`git status`:** `composer.lock`, esa prueba y los documentos de PA-36.
- **Suite SQLite** (sin `.env`, `APP_LOCALE=es`): 1514 pruebas, 11533 aserciones, 0 fallas, 26 omitidas,
  4 min 31 s.
- **Pint** (`--test` sobre la prueba): marca `fully_qualified_strict_types`, `php_unit_method_casing` y
  `ordered_imports`, los mismos que en el archivo de `f237551` (deuda previa; no se aplicó).

## Avisos que quedan

**Ninguno** (DEP-07, 2026-12-27): `composer audit` no encuentra avisos de ninguna severidad. La meta de
PA-36 (sin avisos altos ni críticos) se cumple. Se repite antes del PR.

## Avisos que había antes de DEP-07 (histórico)

Los 15 avisos de Filament que quedaban en `f237551`, con Filament en 5.10.3. **DEP-07 los cerró todos.**
La severidad es la de los avisos de GitHub (Composer no la trae).

| Paquete | Aviso | Severidad | La arregla |
|---|---|---|---|
| `filament/actions` | PKSA-tpx2-95gx-cb2w (se puede saltar la autorización de una acción montada) | **Alta** | 5.12.1 |
| `filament/forms` | PKSA-2w2n-n82j-hmx2 (XSS guardado en menciones del RichEditor) | **Alta** | 5.12.0 |
| `filament/forms` | PKSA-7wxf-hrmk-xkm8 (ejecución de JavaScript en el RichEditor) | **Alta** | 5.12.1 |
| `filament/schemas` | PKSA-np4m-hwxw-9pty (autorización de acción montada) | **Alta** | 5.12.1 |
| `filament/tables` | PKSA-xr2x-4r3c-vyzp (autorización de acción montada) | **Alta** | 5.12.1 |
| `filament/actions` | PKSA-1pqh-tc6v-njnt, PKSA-r75t-g5cb-68p7 | Media | 5.12.0 |
| `filament/actions` | PKSA-jqyf-y4dp-yn1w, PKSA-mbjx-ngff-qg4s | Media | 5.12.1 |
| `filament/forms` | PKSA-td9n-qp6m-qm98 | Media | 5.12.0 |
| `filament/forms` | PKSA-4k7r-snr5-8hd7, PKSA-x99b-t2jn-wjv2 | Media | 5.12.1 |
| `filament/notifications` | PKSA-8gdx-rksd-rnc6 | Media | 5.12.1 |
| `filament/support` | PKSA-cpw3-q519-4vhp | Media | 5.12.1 |
| `filament/tables` | PKSA-c22q-2jy3-vw17 | Media | 5.12.1 |

## Paquetes detenidos por pedir cambios de código

**Ninguno.** Filament estuvo detenido en 5.10.3 en `f237551`, porque la 5.12.x rechaza el motivo que llega
como arreglo (`textualState`, en `CanBeValidated`) y la prueba de DOC-26 CA-14 esperaba que no hubiera
errores. José decidió el 2026-12-27 ajustar esa prueba y subirlo (plan, «Decisión de José»). Con 5.12.7
sale «El campo motivo del cambio debe ser texto.», sin error del servidor.
