#!/bin/bash
# すべてのテストを順番に実行する
# 使い方: 簡易サーバーを起動してから(tests/lib.sh の説明を参照)  bash tests/run_all.sh
cd "$(dirname "$0")/.." || exit 2

total_fail=0
summary=()
for t in test_public test_products test_cart test_order test_login test_admin; do
    echo
    echo "################ $t ################"
    bash "tests/$t.sh"
    code=$?
    summary+=("$t: $([ $code -eq 0 ] && echo 合格 || echo "不合格(終了コード $code)")")
    [ $code -ne 0 ] && total_fail=$((total_fail + 1))
done

echo
echo "################ まとめ ################"
printf '%s\n' "${summary[@]}"
[ $total_fail -eq 0 ]
