* { box-sizing: border-box; }
body { margin: 0; background: #e2e8f0; color: #000; font: 12px/1.4 Arial, Helvetica, sans-serif; }
.bar { position: sticky; top: 0; background: #0f172a; color: #fff; padding: 8px 16px; display: flex; justify-content: space-between; align-items: center; font-size: 14px; }
.bar button, .bar a { background: #f59e0b; color: #000; border: 0; border-radius: 8px; padding: 7px 14px; font-weight: 700; text-decoration: none; font-size: 14px; cursor: pointer; }
.bar a { background: #334155; color: #fff; }
.sheet { background: #fff; margin: 20px auto; }
table { width: 100%; border-collapse: collapse; }
th, td { border: 1px solid #555; padding: 5px 4px; }
.r { text-align: right; } .c { text-align: center; }
.row { display: flex; justify-content: space-between; gap: 10px; }
.sign { border-top: 1px solid #000; padding-top: 3px; text-align: center; }
.seal { border: 1px dashed #777; text-align: center; color: #555; font-size: 10px; display: flex; align-items: flex-end; justify-content: center; padding-bottom: 3px; }
@media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0 !important; padding: 0 !important; } }
