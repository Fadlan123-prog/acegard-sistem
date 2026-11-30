<style>
    @page { margin: 1.1cm 1.2cm; size: A4; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Helvetica, Arial, sans-serif; font-size: 10.5px; line-height: 1.5; color: #14171f; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; text-align: left; padding: 0; }
    .muted { color: #4b5565; }
    .r { text-align: right; }
    .b { font-weight: bold; }
    .h3 { font-size: 8.5px; text-transform: uppercase; letter-spacing: 1px; color: #4b5565; font-weight: bold; margin: 0 0 5px; }
    .logo { width: 128px; }
    .hdline { border-top: 2px solid #14171f; margin-top: 12px; }
    .ttl { font-size: 20px; font-weight: bold; letter-spacing: 2px; }
    .stamp { display: inline-block; margin-top: 5px; padding: 2px 9px; border: 1.2px solid; font-weight: bold; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; }
    .stamp.paid { color: #0e7a49; border-color: #0e7a49; background: #e3f5ec; }
    .stamp.partial { color: #9a5b00; border-color: #9a5b00; background: #fff4dc; }
    .stamp.unpaid { color: #b42318; border-color: #b42318; background: #fde8e6; }
    .box { border: 1px solid #d5dae3; padding: 8px 11px; }
    .kv td { padding: 1.5px 0; }
    .kv td:first-child { width: 78px; color: #4b5565; }
    table.items th { font-size: 8.5px; text-transform: uppercase; letter-spacing: .8px; color: #4b5565; padding: 5px 6px; border-bottom: 1.5px solid #14171f; }
    table.items td { padding: 6px; border-bottom: 1px solid #e3e7ee; }
    .sum td { padding: 2px 0; }
    .sum .tot td { border-top: 1.5px solid #14171f; padding-top: 5px; font-weight: bold; }
    .sum .sub td { color: #4b5565; font-size: 9.5px; padding-left: 8px; }
    .due { background: #14171f; color: #ffffff; padding: 8px 12px; margin-top: 8px; }
    .due.paid { background: #0e7a49; }
    .due td { color: #ffffff; vertical-align: middle; padding: 2px 0; }
    .due .lbl { font-size: 8.5px; text-transform: uppercase; letter-spacing: 1px; line-height: 1.2; }
    .due .amt { font-size: 15px; font-weight: bold; text-align: right; line-height: 1.2; }
    .methodbox { margin-top: 8px; border: 1.5px solid #14171f; background: #f6f7fa; }
    table.method { width: 100%; }
    table.method td { padding: 8px 11px; vertical-align: middle; }
    table.method .lbl { font-size: 8.5px; text-transform: uppercase; letter-spacing: 1px; color: #4b5565; font-weight: bold; }
    table.method .val { text-align: right; font-size: 14px; font-weight: bold; letter-spacing: 1.5px; color: #14171f; }
    .acc { font-size: 14px; font-weight: bold; letter-spacing: 1px; margin: 3px 0; }
    .close { margin-top: 14px; }
    .close .note { font-size: 9.5px; color: #4b5565; }
    .seal { text-align: center; }
    .seal img.cap { width: 88px; margin: 2px auto 0; }
    .seal img.sig { height: 40px; margin: -14px auto 0; }
    .seal .blank { height: 22px; }
    .seal .name { font-weight: bold; font-size: 11px; }
    .seal .dig { font-size: 8.5px; color: #155eef; }
    .tcTitle { margin-top: 14px; font-size: 13px; font-weight: bold; letter-spacing: 1.5px; }
    .tc h4 { margin: 12px 0 3px; font-size: 11px; }
    .tc p.sub { font-weight: bold; margin: 5px 0 1px; }
    .tc ol { margin: 0; padding-left: 16px; }
    .tc li { margin-bottom: 2px; color: #2a303c; }
    .tc .small { font-size: 9.5px; color: #4b5565; }
    .pgbreak { page-break-before: always; }
    /* Pratinjau di browser (iframe): lembar putih selebar A4, halaman dipisah garis */
    body.web { max-width: 794px; margin: 0 auto; padding: 28px 34px 36px; background: #ffffff; }
    body.web .pgbreak { border-top: 1px dashed #c4cad6; margin: 34px -34px 28px; }
</style>
