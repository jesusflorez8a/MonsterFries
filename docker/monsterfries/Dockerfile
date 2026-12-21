# Monster Fries image: the published OSPOS image plus the Monster Fries theme, product grid and
# table map plugins and seeder.
#
# header.php and login.php in the published image already have their CSS/JS bundles injected
# by the frontend build, so they are patched in place instead of being replaced by the
# repository's source views. register.php, Sales.php, Sale_lib.php and the es-MX cost and price
# labels carry Monster Fries changes and have no build output, so they are copied as is.
FROM jekkos/opensourcepos:master

COPY app/Database/Seeds/MonsterFriesSeeder.php /app/app/Database/Seeds/MonsterFriesSeeder.php
COPY app/Plugins/MenuGridPlugin /app/app/Plugins/MenuGridPlugin
COPY app/Plugins/TableServicePlugin /app/app/Plugins/TableServicePlugin
COPY app/Views/sales/register.php /app/app/Views/sales/register.php
COPY app/Controllers/Sales.php /app/app/Controllers/Sales.php
COPY app/Libraries/Sale_lib.php /app/app/Libraries/Sale_lib.php
COPY app/Language/es-MX/Giftcards.php app/Language/es-MX/Items.php app/Language/es-MX/Reports.php /app/app/Language/es-MX/
COPY public/css/monsterfries.css /app/public/css/monsterfries.css
COPY public/images/monsterfries /app/public/images/monsterfries

# On Docker Desktop for Windows a browser connection sometimes reaches Apache without its request,
# and Apache waits 20 s for the headers before closing it and letting the browser retry. Waiting
# 5 s keeps that stall short; requests on a local network send their headers at once.
RUN printf '%s\n' 'RequestReadTimeout header=5-20,minrate=500 body=10,minrate=500' > /etc/apache2/conf-available/monsterfries-timeouts.conf \
    && a2enconf monsterfries-timeouts

RUN grep -q 'css/monsterfries.css' /app/app/Views/partial/header.php \
    || sed -i "s#^\(\s*\)<?= view('partial/header_js') ?>#\1<link rel=\"stylesheet\" href=\"css/monsterfries.css\">\n\n&#" /app/app/Views/partial/header.php; \
    grep -q 'css/monsterfries.css' /app/app/Views/login.php \
    || sed -i 's#^\(\s*\)<link rel="stylesheet" href="css/login.css">#&\n\1<link rel="stylesheet" href="css/monsterfries.css">#' /app/app/Views/login.php; \
    grep -q 'css/monsterfries.css' /app/app/Views/partial/header.php \
    && grep -q 'css/monsterfries.css' /app/app/Views/login.php \
    && grep -q 'sales_register_item_picker' /app/app/Views/sales/register.php \
    && chown -R root:www-data /app/app/Database/Seeds/MonsterFriesSeeder.php /app/app/Plugins/MenuGridPlugin /app/app/Plugins/TableServicePlugin \
        /app/app/Views/sales/register.php /app/app/Controllers/Sales.php /app/app/Libraries/Sale_lib.php /app/public/css/monsterfries.css /app/public/images/monsterfries \
    && chmod -R go-w,o=,g+rX /app/app/Database/Seeds/MonsterFriesSeeder.php /app/app/Plugins/MenuGridPlugin /app/app/Plugins/TableServicePlugin \
        /app/app/Views/sales/register.php /app/app/Controllers/Sales.php /app/app/Libraries/Sale_lib.php /app/public/css/monsterfries.css /app/public/images/monsterfries
