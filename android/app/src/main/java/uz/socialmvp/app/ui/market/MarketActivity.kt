package uz.socialmvp.app.ui.market

import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.view.inputmethod.EditorInfo
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Spinner
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import coil.load
import kotlinx.coroutines.launch
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.CouponActionRequest
import uz.socialmvp.app.data.model.MarketActionRequest
import uz.socialmvp.app.data.model.MarketItemDto
import uz.socialmvp.app.data.model.MarketOrderDto
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityMarketBinding
import uz.socialmvp.app.databinding.ItemFeatureCardBinding
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.showFullscreenImageViewer
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.util.UploadHelper

class MarketActivity : AppCompatActivity() {

    private lateinit var binding: ActivityMarketBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: MarketAdapter

    private var activeTab = "all" // all | my | orders
    private var activeType = ""   // "" | physical | digital | service
    private var items = emptyList<MarketItemDto>()
    private var orders = emptyList<MarketOrderDto>()

    private var pickedImgUri: Uri? = null
    private var pickedDigitalUri: Uri? = null
    private var createImgLbl: TextView? = null
    private var createDigLbl: TextView? = null

    private val imgPicker = registerForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            pickedImgUri = uri
            createImgLbl?.text = "🖼 ${UploadHelper.queryDisplayName(this, uri)}"
        }
    }
    private val digitalPicker = registerForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) {
            pickedDigitalUri = uri
            createDigLbl?.text = "💾 ${UploadHelper.queryDisplayName(this, uri)}"
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityMarketBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }
        binding.btnMarketCreate.setOnClickListener { showCreateItemDialog() }
        binding.btnMarketCoupons.setOnClickListener { showCouponsDialog() }

        adapter = MarketAdapter(
            onItemClick = { item -> showItemSheet(item) },
            onOrderClick = { order -> showOrderSheet(order) },
            onImageClick = { url, title -> showFullscreenImageViewer(url, title) }
        )
        binding.rvMarket.layoutManager = LinearLayoutManager(this)
        binding.rvMarket.adapter = adapter

        binding.swipeMarket.setOnRefreshListener { loadMarket() }
        binding.btnMarketSearch.setOnClickListener { loadMarket() }
        binding.etMarketSearch.setOnEditorActionListener { _, actionId, _ ->
            if (actionId == EditorInfo.IME_ACTION_SEARCH) {
                loadMarket()
                true
            } else false
        }

        binding.tabMarketAll.setOnClickListener { selectTab("all") }
        binding.tabMarketMy.setOnClickListener { selectTab("my") }
        binding.tabMarketOrders.setOnClickListener { selectTab("orders") }

        binding.chipTypeAll.setOnClickListener { selectType("") }
        binding.chipTypePhysical.setOnClickListener { selectType("physical") }
        binding.chipTypeDigital.setOnClickListener { selectType("digital") }
        binding.chipTypeService.setOnClickListener { selectType("service") }

        updateTabsUi()
        loadMarket()
    }

    private fun selectTab(tab: String) {
        activeTab = tab
        updateTabsUi()
        if (tab == "orders") renderCurrentList() else loadMarket()
    }

    private fun selectType(type: String) {
        activeType = type
        updateTabsUi()
        loadMarket()
    }

    private fun updateTabsUi() {
        val white = 0xFFFFFFFF.toInt()
        val normal = ContextCompat.getColor(this, R.color.text_primary)
        listOf(
            binding.tabMarketAll to "all",
            binding.tabMarketMy to "my",
            binding.tabMarketOrders to "orders"
        ).forEach { (tv, code) ->
            val on = activeTab == code
            tv.setBackgroundResource(if (on) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (on) white else normal)
        }
        binding.hsvMarketTypes.visibility = if (activeTab == "orders") View.GONE else View.VISIBLE
        listOf(
            binding.chipTypeAll to "",
            binding.chipTypePhysical to "physical",
            binding.chipTypeDigital to "digital",
            binding.chipTypeService to "service"
        ).forEach { (tv, code) ->
            val on = activeType == code
            tv.setBackgroundResource(if (on) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (on) white else normal)
        }
    }

    private fun loadMarket() {
        if (!binding.swipeMarket.isRefreshing) binding.progressMarket.visibility = View.VISIBLE
        val q = binding.etMarketSearch.text?.toString()?.trim().orEmpty()
        val filterParam = if (activeTab == "orders") "all" else activeTab
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getMarket(filter = filterParam, itemType = activeType, q = q)
                items = res.items
                orders = res.orders
                binding.tvMarketBalance.text = "💳 ${res.walletBalanceUzs} so'm • 🪙 ${res.coinsBalance}"
                renderCurrentList()
            }.onFailure {
                Toast.makeText(this@MarketActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
            binding.progressMarket.visibility = View.GONE
            binding.swipeMarket.isRefreshing = false
        }
    }

    private fun renderCurrentList() {
        val rows = if (activeTab == "orders") {
            orders.map { Row.OrderRow(it) }
        } else {
            items.map { Row.ItemRow(it) }
        }
        adapter.submit(rows)
        binding.tvMarketEmpty.visibility = if (rows.isEmpty()) View.VISIBLE else View.GONE
    }

    private fun showItemSheet(item: MarketItemDto) {
        val actions = mutableListOf<SheetAction>()
        if (!item.isMine) {
            if (item.priceUzs > 0) {
                actions.add(SheetAction("💳", "Hamyondan sotib olish (${item.priceUzs} so'm)", "Escrow himoyasi bilan xarid") {
                    confirmBuy(item, "uzs")
                })
            }
            if (item.priceCoins > 0) {
                actions.add(SheetAction("🪙", "Tanga bilan sotib olish (${item.priceCoins} 🪙)", "Escrow himoyasi bilan xarid") {
                    confirmBuy(item, "coins")
                })
            }
        }
        if ((item.isMine || item.isPurchased) && !item.digitalFilePath.isNullOrBlank()) {
            val fileUrl = RetrofitClient.resolveUrl(item.digitalFilePath, tokenManager)
            actions.add(SheetAction("📥", "Raqamli faylni ochish", item.digitalFileName ?: "Yuklab olish") {
                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(fileUrl))) }
            })
        }
        if (item.isMine) {
            actions.add(SheetAction("🗑", "Sotuvdan olish (Arxivlash)", isDestructive = true) {
                performMarketAction(MarketActionRequest(subAction = "archive", itemId = item.id))
            })
        }
        if (actions.isEmpty()) {
            Toast.makeText(this, "Amallar mavjud emas", Toast.LENGTH_SHORT).show()
            return
        }
        showModernBottomSheet(item.title, "@${item.sellerUsername} • ${item.category}", actions)
    }

    private fun confirmBuy(item: MarketItemDto, currency: String) {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 16, 40, 8)
        }
        val etPromo = EditText(this).apply { hint = "Promo-kod (ixtiyoriy, masalan: BAHOR20)" }
        val etNote = EditText(this).apply { hint = "Yetkazish manzili yoki izoh (ixtiyoriy)" }
        box.addView(etPromo)
        box.addView(etNote)

        val priceLbl = if (currency == "coins") "${item.priceCoins} 🪙" else "${item.priceUzs} so'm"
        AlertDialog.Builder(this)
            .setTitle("🛒 ${item.title}")
            .setMessage("Narx: $priceLbl\nMablag' Escrow himoyasida ushlab turiladi va siz \"Qabul qildim\" tugmasini bosganingizdan keyin sotuvchiga o'tadi.")
            .setView(box)
            .setPositiveButton("Xarid qilish") { _, _ ->
                performMarketAction(
                    MarketActionRequest(
                        subAction = "buy",
                        itemId = item.id,
                        currency = currency,
                        buyerNote = etNote.text?.toString()?.trim()?.takeIf { it.isNotEmpty() },
                        promoCode = etPromo.text?.toString()?.trim()?.uppercase()?.takeIf { it.isNotEmpty() }
                    )
                )
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showCouponsDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching { api.getCoupons() }
                .onSuccess { res ->
                    val box = LinearLayout(this@MarketActivity).apply {
                        orientation = LinearLayout.VERTICAL
                        setPadding(36, 20, 36, 8)
                    }
                    val etCode = EditText(this@MarketActivity).apply { hint = "Yangi kod (masalan: CHEGIRMA15)" }
                    val etPct = EditText(this@MarketActivity).apply {
                        hint = "Chegirma % (5..80)"
                        inputType = android.text.InputType.TYPE_CLASS_NUMBER
                        setText("15")
                    }
                    val createBtn = Button(this@MarketActivity).apply {
                        text = "+ Promo-kod yaratish"
                        isAllCaps = false
                    }
                    box.addView(etCode)
                    box.addView(etPct)
                    box.addView(createBtn)

                    var dlg: AlertDialog? = null
                    createBtn.setOnClickListener {
                        val code = etCode.text?.toString()?.trim()?.uppercase().orEmpty()
                        val pct = etPct.text?.toString()?.trim()?.toIntOrNull() ?: 15
                        if (code.length < 3) {
                            Toast.makeText(this@MarketActivity, "Kod kamida 3 ta belgi", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        createBtn.isEnabled = false
                        lifecycleScope.launch {
                            runCatching {
                                api.couponAction(request = CouponActionRequest("create", code = code, discountPercent = pct))
                            }.onSuccess { r ->
                                Toast.makeText(this@MarketActivity, r.message ?: "Yaratildi", Toast.LENGTH_SHORT).show()
                                dlg?.dismiss()
                                showCouponsDialog()
                            }.onFailure { err ->
                                createBtn.isEnabled = true
                                Toast.makeText(this@MarketActivity, RetrofitClient.parseError(err), Toast.LENGTH_SHORT).show()
                            }
                        }
                    }

                    res.coupons.forEach { c ->
                        val tv = TextView(this@MarketActivity).apply {
                            text = "• ${c.code} (-${c.discountPercent}%) • ${c.usedCount}/${if (c.maxUses > 0) c.maxUses else "∞"} • ${if (c.isActive) "Faol" else "Pauza"} (bosish = almashtirish)"
                            setPadding(0, 14, 0, 6)
                            setOnClickListener {
                                lifecycleScope.launch {
                                    runCatching { api.couponAction(request = CouponActionRequest("toggle", couponId = c.id)) }
                                        .onSuccess {
                                            dlg?.dismiss()
                                            showCouponsDialog()
                                        }
                                }
                            }
                        }
                        box.addView(tv)
                    }

                    dlg = AlertDialog.Builder(this@MarketActivity)
                        .setTitle("🏷 Chegirma Promo-kodlarim")
                        .setView(box)
                        .setNegativeButton("Yopish", null)
                        .show()
                }
                .onFailure {
                    Toast.makeText(this@MarketActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
                }
        }
    }

    private fun showReviewDialog(order: MarketOrderDto) {
        var selectedRating = (order.myRating ?: 5).coerceIn(1, 5)
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(40, 16, 40, 8)
        }
        val tvStars = TextView(this).apply {
            text = "Baho: ${"★".repeat(selectedRating)}${"☆".repeat(5 - selectedRating)} ($selectedRating/5)"
            textSize = 16f
            setPadding(0, 4, 0, 12)
            setOnClickListener {
                selectedRating = if (selectedRating >= 5) 1 else selectedRating + 1
                text = "Baho: ${"★".repeat(selectedRating)}${"☆".repeat(5 - selectedRating)} ($selectedRating/5)"
            }
        }
        val etComment = EditText(this).apply {
            hint = "Mahsulot haqida sharh yozing (ixtiyoriy)"
            setText(order.myReview.orEmpty())
        }
        box.addView(tvStars)
        box.addView(etComment)

        AlertDialog.Builder(this)
            .setTitle("★ Baholash — ${order.itemTitle}")
            .setMessage("Yulduzni o'zgartirish uchun ustiga bosing:")
            .setView(box)
            .setPositiveButton("Saqlash") { _, _ ->
                performMarketAction(
                    MarketActionRequest(
                        subAction = "review",
                        orderId = order.id,
                        rating = selectedRating,
                        comment = etComment.text?.toString()?.trim().orEmpty()
                    )
                )
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun showOrderSheet(order: MarketOrderDto) {
        val actions = mutableListOf<SheetAction>()
        if (!order.isBuyer && order.status == "escrow") {
            actions.add(SheetAction("📦", "Yetkazildi deb belgilash", "Xaridorga xabar yuboriladi") {
                performMarketAction(MarketActionRequest(subAction = "deliver", orderId = order.id))
            })
        }
        if (order.isBuyer && (order.status == "escrow" || order.status == "delivered")) {
            actions.add(SheetAction("✅", "Qabul qildim", "Escrow mablag'ini sotuvchiga o'tkazish") {
                performMarketAction(MarketActionRequest(subAction = "confirm", orderId = order.id))
            })
        }
        if (order.isBuyer && order.status == "completed") {
            val lbl = if (order.myRating != null) "★ ${order.myRating}/5 Sharhni tahrirlash" else "★ Baholash va sharh yozish"
            actions.add(SheetAction("⭐", lbl) {
                showReviewDialog(order)
            })
        }
        if (order.status == "escrow" || (!order.isBuyer && order.status == "delivered")) {
            actions.add(SheetAction("↩️", "Bekor qilish va qaytarish", isDestructive = true) {
                performMarketAction(MarketActionRequest(subAction = "cancel", orderId = order.id))
            })
        }
        if (order.isBuyer && !order.digitalFilePath.isNullOrBlank() && order.status != "cancelled") {
            val fileUrl = RetrofitClient.resolveUrl(order.digitalFilePath, tokenManager)
            actions.add(SheetAction("📥", "Raqamli faylni ochish", order.digitalFileName) {
                runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(fileUrl))) }
            })
        }
        if (actions.isEmpty()) {
            Toast.makeText(this, "Buyurtma holati: ${order.status}", Toast.LENGTH_SHORT).show()
            return
        }
        showModernBottomSheet("Buyurtma #${order.id}", "${order.itemTitle} • ${order.status}", actions)
    }

    private fun performMarketAction(req: MarketActionRequest) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.marketAction(req)
                Toast.makeText(this@MarketActivity, res.message ?: "Bajarildi", Toast.LENGTH_SHORT).show()
                loadMarket()
            }.onFailure {
                Toast.makeText(this@MarketActivity, RetrofitClient.parseError(it), Toast.LENGTH_LONG).show()
            }
        }
    }

    private fun showCreateItemDialog() {
        pickedImgUri = null
        pickedDigitalUri = null
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 24, 44, 8)
        }
        val etTitle = EditText(this).apply { hint = "Mahsulot yoki xizmat nomi" }
        val etDesc = EditText(this).apply { hint = "Tavsif (kamida 4 belgi)" }
        val etCat = EditText(this).apply {
            hint = "Toifa (masalan: IT, Dizayn)"
            setText("Umumiy")
        }
        val typeCodes = arrayOf("physical", "digital", "service")
        val typeLabels = arrayOf("📦 Fizik mahsulot", "💾 Raqamli fayl", "🛠 Xizmat / Freelance")
        val spType = Spinner(this).apply {
            adapter = ArrayAdapter(this@MarketActivity, android.R.layout.simple_spinner_dropdown_item, typeLabels)
        }
        val etUzs = EditText(this).apply {
            hint = "Narx (so'm, ixtiyoriy)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val etCoins = EditText(this).apply {
            hint = "Narx (tanga 🪙, ixtiyoriy)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val tvImg = TextView(this).apply {
            text = "🖼 Rasm tanlanmagan"
            textSize = 12.5f
            setPadding(0, 12, 0, 4)
        }
        createImgLbl = tvImg
        val btnImg = Button(this).apply {
            text = "Rasm biriktirish"
            setOnClickListener { imgPicker.launch("image/*") }
        }
        val tvDig = TextView(this).apply {
            text = "💾 Raqamli fayl (raqamli tovar bo'lsa)"
            textSize = 12.5f
            setPadding(0, 8, 0, 4)
        }
        createDigLbl = tvDig
        val btnDig = Button(this).apply {
            text = "Fayl tanlash"
            setOnClickListener { digitalPicker.launch(arrayOf("*/*")) }
        }
        listOf(etTitle, etDesc, etCat, spType, etUzs, etCoins, tvImg, btnImg, tvDig, btnDig).forEach { box.addView(it) }

        val scroll = android.widget.ScrollView(this).apply { addView(box) }
        AlertDialog.Builder(this)
            .setTitle("🛒 Yangi e'lon qo'shish")
            .setView(scroll)
            .setPositiveButton("Joylashtirish") { _, _ ->
                val title = etTitle.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                val cat = etCat.text.toString().trim().ifBlank { "Umumiy" }
                val type = typeCodes.getOrElse(spType.selectedItemPosition) { "physical" }
                val uzs = etUzs.text.toString().toLongOrNull() ?: 0L
                val coins = etCoins.text.toString().toIntOrNull() ?: 0
                if (title.length < 2 || desc.length < 4 || (uzs <= 0 && coins <= 0)) {
                    Toast.makeText(this, "Nom, tavsif va kamida bitta narx kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                uploadMarketItem(title, desc, cat, type, uzs, coins)
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun uploadMarketItem(title: String, desc: String, cat: String, type: String, uzs: Long, coins: Int) {
        val imgTemp = pickedImgUri?.let { UploadHelper.copyUriToCacheFile(this, it, "mkt_img", 6L * 1024L * 1024L) }
        val digTemp = pickedDigitalUri?.let { UploadHelper.copyUriToCacheFile(this, it, "mkt_dig", 35L * 1024L * 1024L) }
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.createMarketItem(
                    subAction = UploadHelper.textPart("create"),
                    title = UploadHelper.textPart(title),
                    description = UploadHelper.textPart(desc),
                    category = UploadHelper.textPart(cat),
                    itemType = UploadHelper.textPart(type),
                    priceUzs = UploadHelper.textPart(uzs.toString()),
                    priceCoins = UploadHelper.textPart(coins.toString()),
                    stockCount = UploadHelper.textPart(if (type == "physical") "5" else "99"),
                    image = imgTemp?.let { UploadHelper.filePart("image", it.first, it.second) },
                    digitalFile = digTemp?.let { UploadHelper.filePart("digital_file", it.first, it.second) }
                )
                Toast.makeText(this@MarketActivity, res.message ?: "E'lon joylandi!", Toast.LENGTH_SHORT).show()
                loadMarket()
            } catch (e: Exception) {
                Toast.makeText(this@MarketActivity, RetrofitClient.parseError(e), Toast.LENGTH_LONG).show()
            } finally {
                imgTemp?.first?.delete()
                digTemp?.first?.delete()
            }
        }
    }

    private sealed class Row {
        data class ItemRow(val item: MarketItemDto) : Row()
        data class OrderRow(val order: MarketOrderDto) : Row()
    }

    private inner class MarketAdapter(
        private val onItemClick: (MarketItemDto) -> Unit,
        private val onOrderClick: (MarketOrderDto) -> Unit,
        private val onImageClick: (String, String) -> Unit
    ) : RecyclerView.Adapter<MarketAdapter.Holder>() {

        private var list: List<Row> = emptyList()

        fun submit(rows: List<Row>) {
            list = rows
            notifyDataSetChanged()
        }

        inner class Holder(val b: ItemFeatureCardBinding) : RecyclerView.ViewHolder(b.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder =
            Holder(ItemFeatureCardBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun getItemCount(): Int = list.size

        override fun onBindViewHolder(holder: Holder, position: Int) {
            val b = holder.b
            when (val row = list[position]) {
                is Row.ItemRow -> {
                    val m = row.item
                    val typeLabel = when (m.itemType) {
                        "digital" -> "💾 Raqamli"
                        "service" -> "🛠 Xizmat"
                        else -> "📦 Fizik"
                    }
                    b.tvFeatureBadge.text = "$typeLabel • ${m.category}"
                    val ratingTag = if (m.ratingCount > 0) " • ★ ${m.ratingAvg} (${m.ratingCount})" else ""
                    b.tvFeatureMetaTop.text = "@${m.sellerUsername} • Sotildi: ${m.salesCount}$ratingTag"
                    b.tvFeatureTitle.text = m.title
                    b.tvFeatureSubtitle.text = m.description

                    val prices = mutableListOf<String>()
                    if (m.priceUzs > 0) prices.add("${m.priceUzs} so'm")
                    if (m.priceCoins > 0) prices.add("${m.priceCoins} 🪙")
                    b.tvFeatureMeta.text = prices.joinToString("  |  ")

                    if (!m.imagePath.isNullOrBlank()) {
                        val url = RetrofitClient.resolveUrl(m.imagePath, tokenManager)
                        b.ivFeatureImage.visibility = View.VISIBLE
                        b.ivFeatureImage.load(url) { crossfade(true) }
                        b.ivFeatureImage.setOnClickListener { onImageClick(url, m.title) }
                    } else {
                        b.ivFeatureImage.visibility = View.GONE
                    }

                    b.btnFeatureSecondary.visibility = View.GONE
                    b.btnFeaturePrimary.visibility = View.VISIBLE
                    b.btnFeaturePrimary.text = when {
                        m.isMine -> "Boshqarish"
                        m.isPurchased -> "✅ Olingan"
                        else -> "🛒 Sotib olish"
                    }
                    b.btnFeaturePrimary.setOnClickListener { onItemClick(m) }
                    b.root.setOnClickListener { onItemClick(m) }
                }
                is Row.OrderRow -> {
                    val o = row.order
                    b.ivFeatureImage.visibility = View.GONE
                    val statusUz = when (o.status) {
                        "escrow" -> "🔒 Escrowda"
                        "delivered" -> "📦 Yetkazildi"
                        "completed" -> "✅ Yakunlangan"
                        "cancelled" -> "↩️ Bekor qilingan"
                        else -> o.status
                    }
                    b.tvFeatureBadge.text = statusUz
                    b.tvFeatureMetaTop.text = if (o.isBuyer) "Sotuvchi: @${o.sellerUsername}" else "Xaridor: @${o.buyerUsername}"
                    b.tvFeatureTitle.text = "#${o.id} • ${o.itemTitle}"
                    b.tvFeatureSubtitle.text = o.buyerNote ?: "Escrow xavfsiz bitim • ${o.createdAt}"
                    val cur = if (o.currency == "coins") "🪙" else "so'm"
                    b.tvFeatureMeta.text = "Summa: ${o.amount} $cur"

                    b.btnFeatureSecondary.visibility = View.GONE
                    b.btnFeaturePrimary.visibility = View.VISIBLE
                    b.btnFeaturePrimary.text = "Amallar"
                    b.btnFeaturePrimary.setOnClickListener { onOrderClick(o) }
                    b.root.setOnClickListener { onOrderClick(o) }
                }
            }
        }
    }
}
