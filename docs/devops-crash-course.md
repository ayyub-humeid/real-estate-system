# كراش كورس DevOps لنشر QAWAMIX على VPS

الأمثلة هون للفهم. الملفات النهائية بنكتبها سوا يوم التنصيب.

> في الأوامر: `SERVER_IP` هو عنوان السيرفر، و `deploy` اسم المستخدم. بدّلهم بقيمك.

## 1. الصورة الكبيرة

```
المستخدم ──HTTPS──> Caddy (بورت 443)
                       │
                       ▼
                    app (Laravel + Apache) ──> db (PostgreSQL)
                    queue (المهام بالخلفية) ──> db
                    scheduler (المهام المجدولة) ──> db
                       │
                       ▼
              Cloudflare R2 (الملفات والنسخ الاحتياطية)
```

كل صندوق على السيرفر هو **container**، ما عدا R2 فهو برا السيرفر.

## 2. أساسيات Linux

| الأمر | شو بيعمل |
|---|---|
| `pwd` / `ls -la` | وين أنا / شو في هون (مع المخفي) |
| `cd /opt/qawamix` | انتقل لمجلد |
| `nano .env` | عدّل ملف (حفظ `Ctrl+O`، خروج `Ctrl+X`) |
| `cp .env .env.bak` | نسخة من ملف |
| `chmod 600 .env` | بس صاحب الملف بيقرأه |
| `df -h` | مساحة القرص |
| `free -h` | الرام |
| `htop` | مين مستهلك المعالج |
| `sudo ...` | نفّذ بصلاحية المدير |
| `sudo apt update && sudo apt upgrade` | تحديث النظام |

⚠️ `rm -rf` بيمسح بدون رجعة. اقرأ المسار مرتين قبل Enter.

## 3. SSH

المفتاح إله نصين: **private** بيضل على جهازك وما بتبعته لحدا، و **public** (`.pub`) بتحطه على السيرفر.

على جهازك (PowerShell):

```powershell
ssh-keygen -t ed25519
Get-Content $HOME\.ssh\id_ed25519.pub     # هاد اللي بتلصقه بلوحة Hostinger
ssh root@SERVER_IP
```

على السيرفر، أول مرة:

```bash
adduser deploy
usermod -aG sudo deploy
rsync --archive --chown=deploy:deploy ~/.ssh /home/deploy
```

بعدين **من نافذة تانية** جرّب `ssh deploy@SERVER_IP`. إذا دخلت، سكّر الدخول بكلمة السر:

```bash
sudo nano /etc/ssh/sshd_config      # PasswordAuthentication no
                                    # PermitRootLogin no
sudo sshd -T | grep -E "passwordauthentication|permitrootlogin"   # تأكد من القيم الفعلية
sudo systemctl restart ssh
```

⚠️ ما تسكّر النافذة الأولى قبل ما تتأكد إن الدخول شغال. إذا طلعت القيم `yes`، في ملف بـ `/etc/ssh/sshd_config.d/` غالب على تعديلك.

## 4. الجدار الناري

```bash
sudo ufw allow OpenSSH       # قبل التفعيل، وإلا بتنقفل برا
sudo ufw allow 80
sudo ufw allow 443
sudo ufw enable
sudo ufw status
```

⚠️ **Docker بيتجاوز UFW.** أي بورت بتكتبه تحت `ports:` بيصير مفتوح للعالم. عشان هيك قاعدة البيانات ما بنحط إلها `ports` أبداً.

## 5. Docker

| المصطلح | معناه |
|---|---|
| **Dockerfile** | وصفة بناء التطبيق |
| **Image** | الناتج المبني من الوصفة |
| **Container** | نسخة شغالة من الـ image |
| **Volume** | تخزين بيضل حتى لو انمسح الـ container |
| **Compose** | ملف واحد بيشغّل كل الـ containers سوا |

القاعدة الذهبية: **أي إشي مهم لازم يكون بـ volume** (أو برا السيرفر).

| الأمر | شو بيعمل |
|---|---|
| `docker compose up -d --build` | ابنِ وشغّل بالخلفية |
| `docker compose ps` | مين شغال |
| `docker compose logs -f app` | سجل التطبيق مباشرة |
| `docker compose exec app bash` | ادخل جوا الـ container |
| `docker compose exec app php artisan ...` | نفّذ أمر Laravel |
| `docker compose restart app` | إعادة تشغيل |
| `docker compose down` | وقّف الكل (البيانات بتضل) |
| `docker stats` | استهلاك كل container |
| `docker image prune` | امسح الـ images القديمة |

⚠️ `docker compose down -v` بيمسح الـ volumes، يعني **قاعدة البيانات**. ما تستخدمه على الإنتاج.

## 6. شكل `docker-compose.yml` (مثال)

```yaml
services:
  app:
    build: .
    env_file: .env
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped

  queue:
    build: .
    env_file: .env
    command: php artisan queue:work --tries=3 --max-time=3600
    depends_on: [app]
    restart: unless-stopped

  scheduler:
    build: .
    env_file: .env
    command: php artisan schedule:work
    depends_on: [app]
    restart: unless-stopped

  db:
    image: postgres:17
    environment:
      POSTGRES_DB: ${DB_DATABASE}
      POSTGRES_USER: ${DB_USERNAME}
      POSTGRES_PASSWORD: ${DB_PASSWORD}
    volumes:
      - dbdata:/var/lib/postgresql/data
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U ${DB_USERNAME} -d ${DB_DATABASE}"]
      interval: 5s
      retries: 10
    restart: unless-stopped

  caddy:
    image: caddy:2
    ports: ["80:80", "443:443"]
    command: caddy reverse-proxy --from app.example.com --to app:80
    volumes:
      - caddydata:/data
    restart: unless-stopped

volumes:
  dbdata:
  caddydata:
```

- الأسماء (`app`, `db`) بتشتغل كعناوين جوا Docker، فـ `DB_HOST=db`.
- Caddy بيجيب شهادة HTTPS لحاله، بشرط الدومين يكون موجّه على السيرفر.

## 7. ملف `.env`

```ini
APP_ENV=production
APP_DEBUG=false          # مهم: true بتفضح أسرارك بصفحة الخطأ
APP_KEY=                 # انسخ القديم
APP_URL=https://app.example.com
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=qawamix
DB_USERNAME=qawamix
DB_PASSWORD=             # كلمة قوية
FILESYSTEM_DISK=s3
AWS_...                  # نفس قيم R2 الحالية
```

- الـ Dockerfile بيستخدم اتصال `pgsql_direct` وقت التشغيل، فلازم متغيراته تأشر على `db` كمان.
- `.env` **ما بينرفع على GitHub** وما بينبعت بالشات.

## 8. دورة التحديث

```bash
# على جهازك
git push

# على السيرفر
cd /opt/qawamix
git pull
docker compose up -d --build
docker compose logs -f app      # تأكد إنه قام
```

الـ `migrate` وسيدر الصلاحيات بيشتغلوا لحالهم عند تشغيل `app`.

## 9. النسخ الاحتياطي

```bash
# خذ نسخة
docker compose exec -T db pg_dump -U qawamix -Fc qawamix > backup-$(date +%F).dump

# استرجاع (بيستبدل البيانات الحالية، انتبه)
docker compose exec -T db pg_restore -U qawamix -d qawamix --clean --if-exists < backup-2026-12-10.dump
```

- النسخة اللي على نفس السيرفر **مش نسخة احتياطية**. لازم تنرفع على R2.
- نسخة ما جرّبت تسترجعها = ما عندك نسخة. جرّب على قاعدة تجريبية.
- صفحة النسخ الاحتياطي بالنظام بتحتاج `pg_dump` جوا الـ container، فغالباً بدنا نضيف `postgresql-client` للـ Dockerfile.

## 10. لما يخرب إشي

بالترتيب:

1. `docker compose ps` : مين واقع؟
2. `docker compose logs --tail=100 app` : شو الخطأ؟
3. `df -h` و `free -h` : القرص أو الرام امتلوا؟
4. `docker compose exec app tail -n 50 storage/logs/laravel.log` : خطأ Laravel.
5. `docker compose exec app php artisan optimize:clear` : مشاكل الكاش.

| العرض | السبب غالباً |
|---|---|
| 502 | الـ app واقع أو لسا بيقوم |
| 500 | خطأ Laravel، شوف السجل |
| `connection refused` للقاعدة | `DB_HOST` غلط أو `db` مش جاهز |
| تعديل `.env` ما أثّر | اعمل `docker compose up -d` (مش `restart`) |

## 11. خطة يوم التنصيب

1. SSH ومستخدم `deploy` والجدار الناري.
2. تنزيل Docker.
3. `git clone` وكتابة `.env` و `docker-compose.yml`.
4. توجيه الدومين على السيرفر.
5. تشغيل، ثم إنشاء مستخدم super admin وسيدر الخطط.
6. فحص: دخول، رفع ملف، تصدير PDF.
7. نسخة احتياطية وتجربة استرجاعها.

## 12. تدرّب قبل اليوم

على جهازك، إذا عندك Docker Desktop:

```bash
docker run --rm -it ubuntu bash                  # جرّب أوامر Linux بأمان
docker run -d -p 8080:80 --name test nginx       # افتح localhost:8080
docker logs test
docker exec -it test bash
docker rm -f test
```

إذا فهمت الأقسام 3 و 5 و 9، إنت جاهز.
