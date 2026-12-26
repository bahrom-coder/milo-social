package uz.socialmvp.app.ui.shop

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.res.ColorStateList
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import coil.load
import coil.transform.CircleCropTransformation
import kotlinx.coroutines.launch
import uz.socialmvp.app.R
import uz.socialmvp.app.data.local.TokenManager
import uz.socialmvp.app.data.model.CoinShopActionRequest
import uz.socialmvp.app.data.model.CoinShopItemDto
import uz.socialmvp.app.data.model.CoinShopResponse
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityCoinShopBinding
import uz.socialmvp.app.databinding.ItemCoinShopBinding
import uz.socialmvp.app.ui.common.bounceTap
import uz.socialmvp.app.ui.common.showGiftCelebration

class CoinShopActivity : AppCompatActivity() {

    private lateinit var binding: ActivityCoinShopBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: CoinShopAdapter

    private var allItems: List<CoinShopItemDto> = emptyList()
    private var filterMode: String = "all"
    private var currentCoins: Int = 0
    private var equippedFrame: String? = null
    private var equippedBadge: String? = null
    private var busy: Boolean = false

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityCoinShopBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        equippedFrame = tokenManager.getEquippedFrame().takeIf { it.isNotBlank() }
        equippedBadge = tokenManager.getEquippedBadge().takeIf { it.isNotBlank() }

        binding.btnBack.setOnClickListener { finish() }
        binding.btnOpenWheel.setOnClickListener { openCoinWheelDialog() }

        adapter = CoinShopAdapter { item -> onItemActionClicked(item) }
        binding.rvShopItems.layoutManager = LinearLayoutManager(this)
        binding.rvShopItems.adapter = adapter

        binding.swipeShop.setOnRefreshListener { loadCatalog() }
        binding.chipShopAll.setOnClickListener { setFilter("all") }
        binding.chipShopFrames.setOnClickListener { setFilter("frame") }
        binding.chipShopBadges.setOnClickListener { setFilter("badge") }
        binding.chipShopReferral.setOnClickListener { showReferralDialog() }

        renderPreviewHeader()
        updateFilterChips()
        loadCatalog()
    }

    private fun setFilter(mode: String) {
        filterMode = mode
        updateFilterChips()
        applyFilteredList()
    }

    private fun updateFilterChips() {
        val activeColor = 0xFFFFFFFF.toInt()
        val normalColor = ContextCompat.getColor(this, R.color.text_primary)
        listOf(
            binding.chipShopAll to "all",
            binding.chipShopFrames to "frame",
            binding.chipShopBadges to "badge"
        ).forEach { (tv, code) ->
            val selected = (filterMode == code)
            tv.setBackgroundResource(if (selected) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (selected) activeColor else normalColor)
        }
    }

    private fun renderPreviewHeader() {
        val username = tokenManager.getUsername().orEmpty().ifBlank { "foydalanuvchi" }
        val badge = ShopStyleHelper.badgeEmoji(equippedBadge)
        val badgeTag = if (badge.isNotEmpty()) " $badge" else ""
        binding.tvShopPreviewName.text = "@$username$badgeTag"
        binding.tvShopCoinBalance.text = "🪙 $currentCoins"

        val avatarUrl = RetrofitClient.resolveUrl(tokenManager.getAvatarPath(), tokenManager)
        if (avatarUrl.isNotEmpty()) {
            binding.ivShopPreviewAvatar.load(avatarUrl) {
                crossfade(true)
                transformations(CircleCropTransformation())
                placeholder(R.drawable.ic_avatar_default)
                error(R.drawable.ic_avatar_default)
            }
        } else {
            binding.ivShopPreviewAvatar.setImageResource(R.drawable.ic_avatar_default)
        }
        ShopStyleHelper.applyAvatarFrame(binding.ivShopPreviewAvatar, equippedFrame, borderDp = 3)
    }

    private fun loadCatalog() {
        if (!binding.swipeShop.isRefreshing) {
            binding.progressShop.visibility = View.VISIBLE
        }
        lifecycleScope.launch {
            runCatching {
                RetrofitClient.getApiService(tokenManager).getCoinShop()
            }.onSuccess { res ->
                applyServerCatalog(res)
            }.onFailure { err ->
                binding.tvShopEmpty.text = RetrofitClient.parseError(err, "Do'kon yuklanmadi")
                binding.tvShopEmpty.visibility = if (allItems.isEmpty()) View.VISIBLE else View.GONE
            }
            binding.progressShop.visibility = View.GONE
            binding.swipeShop.isRefreshing = false
        }
    }

    private fun applyServerCatalog(res: CoinShopResponse) {
        currentCoins = res.coinsBalance
        equippedFrame = res.equippedFrame?.takeIf { it.isNotBlank() }
        equippedBadge = res.equippedBadge?.takeIf { it.isNotBlank() }
        tokenManager.setEquippedFrame(equippedFrame)
        tokenManager.setEquippedBadge(equippedBadge)
        allItems = res.items
        renderPreviewHeader()
        applyFilteredList()
    }

    private fun applyFilteredList() {
        val visible = when (filterMode) {
            "frame" -> allItems.filter { it.category == "frame" }
            "badge" -> allItems.filter { it.category == "badge" }
            else -> allItems
        }
        adapter.submitList(visible)
        binding.tvShopEmpty.visibility = if (visible.isEmpty()) View.VISIBLE else View.GONE
        if (visible.isEmpty()) {
            binding.tvShopEmpty.text = "Bu toifada mahsulotlar hozircha yo'q"
        }
    }

    private fun onItemActionClicked(item: CoinShopItemDto) {
        if (busy) return
        when {
            item.equipped -> executeAction("unequip", item)
            item.owned -> executeAction("equip", item)
            else -> {
                if (currentCoins < item.priceCoins) {
                    Toast.makeText(
                        this,
                        "Tangalar yetarli emas (${item.priceCoins} tanga kerak, sizda: $currentCoins)",
                        Toast.LENGTH_SHORT
                    ).show()
                    return
                }
                AlertDialog.Builder(this)
                    .setTitle("${item.emoji} ${item.title}")
                    .setMessage(
                        "${item.description}\n\n" +
                            "Narxi: 🪙 ${item.priceCoins} tanga\n" +
                            "Mavjud balans: 🪙 $currentCoins tanga\n\n" +
                            "Sotib olib darhol taqasizmi?"
                    )
                    .setPositiveButton("Sotib olish") { _, _ -> executeAction("buy", item) }
                    .setNegativeButton("Bekor", null)
                    .show()
            }
        }
    }

    private fun executeAction(subAction: String, item: CoinShopItemDto) {
        busy = true
        binding.progressShop.visibility = View.VISIBLE
        lifecycleScope.launch {
            runCatching {
                RetrofitClient.getApiService(tokenManager).coinShopAction(
                    request = CoinShopActionRequest(subAction = subAction, itemCode = item.code)
                )
            }.onSuccess { res ->
                applyServerCatalog(res)
                val msg = res.message?.takeIf { it.isNotBlank() } ?: "Muvaffaqiyatli bajarildi"
                Toast.makeText(this@CoinShopActivity, msg, Toast.LENGTH_SHORT).show()
            }.onFailure { err ->
                Toast.makeText(
                    this@CoinShopActivity,
                    RetrofitClient.parseError(err, "Amalni bajarib bo'lmadi"),
                    Toast.LENGTH_SHORT
                ).show()
            }
            binding.progressShop.visibility = View.GONE
            busy = false
        }
    }

    private fun showReferralDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching { api.getReferral() }
                .onSuccess { res ->
                    val box = LinearLayout(this@CoinShopActivity).apply {
                        orientation = LinearLayout.VERTICAL
                        setPadding(36, 20, 36, 12)
                    }
                    val ref = res.referral
                    val refHeader = TextView(this@CoinShopActivity).apply {
                        text = "🔥 Streak: ${res.streakDays} kun • ⭐ Karma: ${res.karmaPoints}\n" +
                            "🤝 Taklif kodingiz: @${ref?.code ?: tokenManager.getUsername().orEmpty()} " +
                            "(Takliflar: ${ref?.invitedCount ?: 0} ta • +${ref?.inviterBonus ?: 30}🪙/do'st)"
                        textSize = 14f
                        setPadding(0, 0, 0, 16)
                    }
                    box.addView(refHeader)

                    val copyBtn = Button(this@CoinShopActivity).apply {
                        text = "📋 Taklif kodini nusxalash"
                        isAllCaps = false
                        setOnClickListener {
                            val code = ref?.code ?: tokenManager.getUsername().orEmpty()
                            val cm = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
                            cm.setPrimaryClip(ClipData.newPlainText("Milo Taklif", code))
                            Toast.makeText(this@CoinShopActivity, "Kod nusxalandi: $code", Toast.LENGTH_SHORT).show()
                        }
                    }
                    box.addView(copyBtn)

                    AlertDialog.Builder(this@CoinShopActivity)
                        .setTitle("🤝 Do'stlarni taklif qilish")
                        .setView(box)
                        .setNegativeButton("Yopish", null)
                        .show()
                }
                .onFailure {
                    Toast.makeText(this@CoinShopActivity, RetrofitClient.parseError(it, "Yuklanmadi"), Toast.LENGTH_SHORT).show()
                }
        }
    }

    private fun openCoinWheelDialog() {
        val api = RetrofitClient.getApiService(tokenManager)
        val density = resources.displayMetrics.density
        fun px(dp: Int) = (dp * density).toInt()

        val box = android.widget.LinearLayout(this).apply {
            orientation = android.widget.LinearLayout.VERTICAL
            gravity = android.view.Gravity.CENTER_HORIZONTAL
            setPadding(px(22), px(18), px(22), px(8))
        }
        val wheelDisc = android.widget.TextView(this).apply {
            text = "🎡"
            textSize = 68f
            gravity = android.view.Gravity.CENTER
            setBackgroundResource(R.drawable.bg_circle_soft)
            layoutParams = android.widget.LinearLayout.LayoutParams(px(120), px(120)).apply {
                bottomMargin = px(12)
            }
        }
        val tvRewardsStrip = android.widget.TextView(this).apply {
            text = "Yutuqlar: 🪙 5 • 10 • 15 • 20 • 25 • 35 • 50"
            textSize = 12.5f
            gravity = android.view.Gravity.CENTER
            setTextColor(ContextCompat.getColor(this@CoinShopActivity, R.color.text_secondary))
        }
        val tvStatus = android.widget.TextView(this).apply {
            text = "Holat tekshirilmoqda..."
            textSize = 14f
            gravity = android.view.Gravity.CENTER
            setTextColor(ContextCompat.getColor(this@CoinShopActivity, R.color.text_primary))
            setPadding(0, px(10), 0, px(4))
        }
        box.addView(wheelDisc)
        box.addView(tvRewardsStrip)
        box.addView(tvStatus)

        val dlg = AlertDialog.Builder(this)
            .setTitle("🎡 Kunlik Omad Barabani")
            .setView(box)
            .setPositiveButton("🎲 Aylantirish!", null)
            .setNegativeButton("Yopish", null)
            .create()

        dlg.setOnShowListener {
            val btnSpin = dlg.getButton(AlertDialog.BUTTON_POSITIVE)
            btnSpin.isEnabled = false

            fun formatRemain(sec: Int): String {
                val h = sec / 3600
                val m = (sec % 3600) / 60
                return "Keyingi urinish: ${h}s ${m}d dan so'ng"
            }

            lifecycleScope.launch {
                runCatching { api.getCoinWheel() }.onSuccess { st ->
                    if (st.rewards.isNotEmpty()) {
                        tvRewardsStrip.text = "Yutuqlar: 🪙 " + st.rewards.joinToString(" • ")
                    }
                    if (st.canSpin) {
                        tvStatus.text = "✨ Bugungi bepul aylantirish tayyor!"
                        btnSpin.isEnabled = true
                    } else {
                        tvStatus.text = formatRemain(st.secondsUntilNext)
                        btnSpin.isEnabled = false
                    }
                }.onFailure { err ->
                    tvStatus.text = RetrofitClient.parseError(err, "Yuklab bo'lmadi")
                }
            }

            btnSpin.setOnClickListener {
                btnSpin.isEnabled = false
                tvStatus.text = "Baraban aylanmoqda..."
                lifecycleScope.launch {
                    runCatching { api.spinCoinWheel() }.onSuccess { res ->
                        val targetAngle = 1080f + (res.rewardIndex * 51.4f)
                        wheelDisc.animate()
                            .rotationBy(targetAngle)
                            .setDuration(1400L)
                            .setInterpolator(android.view.animation.DecelerateInterpolator(2.2f))
                            .withEndAction {
                                currentCoins = res.coinsBalance
                                renderPreviewHeader()
                                tvStatus.text = res.message ?: "🎉 +${res.rewardCoins} tanga yutdingiz!"
                                showGiftCelebration(
                                    gifUrl = RetrofitClient.resolveUrl("assets/gifts/confetti.gif", tokenManager),
                                    emoji = "🪙",
                                    title = "+${res.rewardCoins} Tanga!",
                                    subtitle = "Omad barabani • Jami: ${res.coinsBalance} 🪙"
                                )
                            }
                            .start()
                    }.onFailure { err ->
                        tvStatus.text = RetrofitClient.parseError(err, "Aylantirib bo'lmadi")
                    }
                }
            }
        }
        dlg.show()
    }

    private class CoinShopAdapter(
        private val onAction: (CoinShopItemDto) -> Unit
    ) : RecyclerView.Adapter<CoinShopAdapter.VH>() {

        private var items: List<CoinShopItemDto> = emptyList()

        fun submitList(list: List<CoinShopItemDto>) {
            items = list
            notifyDataSetChanged()
        }

        class VH(val binding: ItemCoinShopBinding) : RecyclerView.ViewHolder(binding.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): VH {
            val b = ItemCoinShopBinding.inflate(LayoutInflater.from(parent.context), parent, false)
            return VH(b)
        }

        override fun getItemCount(): Int = items.size

        override fun onBindViewHolder(holder: VH, position: Int) {
            val item = items[position]
            val b = holder.binding
            val ctx = b.root.context

            b.tvShopItemEmoji.text = item.emoji.ifBlank { "✨" }
            b.tvShopItemTitle.text = item.title
            b.tvShopItemDesc.text = item.description
            b.tvShopItemCat.text = if (item.category == "frame") "Ramka" else "Nishon"

            if (item.category == "frame") {
                ShopStyleHelper.applyAvatarFrame(b.shopIconRing, item.code, borderDp = 3)
            } else {
                b.shopIconRing.setBackgroundResource(R.drawable.bg_circle_soft)
                b.shopIconRing.setPadding(0, 0, 0, 0)
            }

            val primaryColor = ContextCompat.getColor(ctx, R.color.brand_primary)
            val softPrimary = ContextCompat.getColor(ctx, R.color.brand_primary_soft)
            val softSurface = ContextCompat.getColor(ctx, R.color.surface_soft)
            val textPrimary = ContextCompat.getColor(ctx, R.color.text_primary)

            when {
                item.equipped -> {
                    b.btnShopItemAction.text = "✓ Taqilgan"
                    b.btnShopItemAction.backgroundTintList = ColorStateList.valueOf(softSurface)
                    b.btnShopItemAction.setTextColor(textPrimary)
                }
                item.owned -> {
                    b.btnShopItemAction.text = "Taqish"
                    b.btnShopItemAction.backgroundTintList = ColorStateList.valueOf(softPrimary)
                    b.btnShopItemAction.setTextColor(primaryColor)
                }
                else -> {
                    b.btnShopItemAction.text = "🪙 ${item.priceCoins}"
                    b.btnShopItemAction.backgroundTintList = ColorStateList.valueOf(primaryColor)
                    b.btnShopItemAction.setTextColor(0xFFFFFFFF.toInt())
                }
            }

            b.btnShopItemAction.setOnClickListener {
                it.bounceTap()
                onAction(item)
            }
        }
    }
}
