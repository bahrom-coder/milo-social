package uz.socialmvp.app.ui.events

import android.net.Uri
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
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
import uz.socialmvp.app.data.model.EventActionRequest
import uz.socialmvp.app.data.model.EventDto
import uz.socialmvp.app.data.remote.RetrofitClient
import uz.socialmvp.app.databinding.ActivityEventsBinding
import uz.socialmvp.app.databinding.ItemFeatureCardBinding
import uz.socialmvp.app.ui.common.SheetAction
import uz.socialmvp.app.ui.common.showModernBottomSheet
import uz.socialmvp.app.util.QrBitmapHelper
import uz.socialmvp.app.util.UploadHelper
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

class EventsActivity : AppCompatActivity() {

    private lateinit var binding: ActivityEventsBinding
    private lateinit var tokenManager: TokenManager
    private lateinit var adapter: EventsAdapter

    private var activeFilter = "upcoming" // upcoming | my | tickets
    private var pickedCoverUri: Uri? = null
    private var coverLbl: TextView? = null

    private val coverPicker = registerForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            pickedCoverUri = uri
            coverLbl?.text = "🖼 ${UploadHelper.queryDisplayName(this, uri)}"
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        binding = ActivityEventsBinding.inflate(layoutInflater)
        setContentView(binding.root)

        tokenManager = TokenManager(this)
        binding.btnBack.setOnClickListener { finish() }
        binding.btnCreateEvent.setOnClickListener { showCreateEventDialog() }

        adapter = EventsAdapter { evt -> showEventSheet(evt) }
        binding.rvEvents.layoutManager = LinearLayoutManager(this)
        binding.rvEvents.adapter = adapter

        binding.swipeEvents.setOnRefreshListener { loadEvents() }
        binding.tabEventsUpcoming.setOnClickListener { selectFilter("upcoming") }
        binding.tabEventsMy.setOnClickListener { selectFilter("my") }
        binding.tabEventsTickets.setOnClickListener { selectFilter("tickets") }

        updateTabsUi()
        loadEvents()
    }

    private fun selectFilter(filter: String) {
        activeFilter = filter
        updateTabsUi()
        loadEvents()
    }

    private fun updateTabsUi() {
        val white = 0xFFFFFFFF.toInt()
        val normal = ContextCompat.getColor(this, R.color.text_primary)
        listOf(
            binding.tabEventsUpcoming to "upcoming",
            binding.tabEventsMy to "my",
            binding.tabEventsTickets to "tickets"
        ).forEach { (tv, code) ->
            val on = activeFilter == code
            tv.setBackgroundResource(if (on) R.drawable.bg_pill_blue else R.drawable.bg_chip_soft)
            tv.setTextColor(if (on) white else normal)
        }
    }

    private fun loadEvents() {
        if (!binding.swipeEvents.isRefreshing) binding.progressEvents.visibility = View.VISIBLE
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getEvents(filter = activeFilter)
                adapter.submit(res.events)
                binding.tvEventsEmpty.visibility = if (res.events.isEmpty()) View.VISIBLE else View.GONE
            }.onFailure {
                Toast.makeText(this@EventsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
            binding.progressEvents.visibility = View.GONE
            binding.swipeEvents.isRefreshing = false
        }
    }

    private fun showEventSheet(evt: EventDto) {
        val actions = mutableListOf<SheetAction>()
        val ticket = evt.myTicket
        if (ticket != null) {
            actions.add(SheetAction("🎟", "QR Chiptani ko'rsatish", ticket.ticketCode) {
                showQrTicketDialog(evt)
            })
        }
        if (ticket?.rsvpStatus != "checked_in") {
            val isPaid = (evt.priceUzs > 0 || evt.priceCoins > 0) && !evt.isOrganizer
            if (isPaid) {
                if (evt.priceUzs > 0) {
                    actions.add(SheetAction("💳", "Chipta olish (${evt.priceUzs} so'm)", "Boraman + QR Chipta") {
                        sendRsvp(evt.id, "going", "uzs")
                    })
                }
                if (evt.priceCoins > 0) {
                    actions.add(SheetAction("🪙", "Chipta olish (${evt.priceCoins} 🪙)", "Boraman + QR Chipta") {
                        sendRsvp(evt.id, "going", "coins")
                    })
                }
            } else {
                actions.add(SheetAction("✅", "Boraman (Bepul QR Chipta)") {
                    sendRsvp(evt.id, "going", "uzs")
                })
            }
            actions.add(SheetAction("⭐", "Qiziqaman") {
                sendRsvp(evt.id, "interested", "uzs")
            })
        }
        if (evt.isOrganizer) {
            actions.add(SheetAction("📋", "Ishtirokchilar & QR Check-in") {
                showOrganizerCheckinDialog(evt)
            })
            actions.add(SheetAction("🚫", "Tadbirni bekor qilish", isDestructive = true) {
                cancelEvent(evt.id)
            })
        }
        showModernBottomSheet(evt.title, "${evt.startsAt} • ${evt.locationText.ifBlank { "Online" }}", actions)
    }

    private fun sendRsvp(eventId: Int, status: String, currency: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.eventRsvp(EventActionRequest(subAction = "rsvp", eventId = eventId, rsvpStatus = status, currency = currency))
                Toast.makeText(this@EventsActivity, res.message ?: "Yangilandi", Toast.LENGTH_SHORT).show()
                loadEvents()
            }.onFailure {
                Toast.makeText(this@EventsActivity, RetrofitClient.parseError(it), Toast.LENGTH_LONG).show()
            }
        }
    }

    private fun showQrTicketDialog(evt: EventDto) {
        val ticket = evt.myTicket ?: return
        val qrContent = "MILO_TICKET:${evt.id}:${ticket.ticketCode}"
        val bmp = QrBitmapHelper.generateQrBitmap(qrContent, 520)

        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = android.view.Gravity.CENTER_HORIZONTAL
            setPadding(40, 28, 40, 12)
        }
        box.addView(ImageView(this).apply {
            setImageBitmap(bmp)
            adjustViewBounds = true
        })
        val statusText = when (ticket.rsvpStatus) {
            "checked_in" -> "✅ Kirish tasdiqlangan (${ticket.checkedInAt ?: ""})"
            "going" -> "🎟 Faol QR chipta"
            else -> "⭐ Qiziqish belgilangan"
        }
        box.addView(TextView(this).apply {
            text = "${ticket.ticketCode}\n$statusText"
            gravity = android.view.Gravity.CENTER
            textSize = 14f
            setPadding(0, 14, 0, 0)
        })
        AlertDialog.Builder(this)
            .setTitle("🎟 ${evt.title}")
            .setView(box)
            .setPositiveButton("Yopish", null)
            .show()
    }

    private fun showOrganizerCheckinDialog(evt: EventDto) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.getEvents(filter = "my", eventId = evt.id)
                val lines = if (res.attendees.isEmpty()) {
                    "Hali ishtirokchilar yo'q."
                } else {
                    res.attendees.joinToString("\n") { a ->
                        val chk = if (a.checkedInAt != null) "✅" else "⏳"
                        "$chk @${a.username} — ${a.ticketCode} (${a.rsvpStatus})"
                    }
                }
                val box = LinearLayout(this@EventsActivity).apply {
                    orientation = LinearLayout.VERTICAL
                    setPadding(40, 20, 40, 8)
                }
                box.addView(TextView(this@EventsActivity).apply {
                    text = lines
                    textSize = 13f
                })
                val etCode = EditText(this@EventsActivity).apply {
                    hint = "Chipta kodi (masalan: MILO-EVT-...)"
                }
                box.addView(etCode)
                AlertDialog.Builder(this@EventsActivity)
                    .setTitle("📋 Check-in (${res.attendees.size})")
                    .setView(box)
                    .setPositiveButton("Check-in qilish") { _, _ ->
                        val code = etCode.text.toString().trim()
                        if (code.isNotEmpty()) performCheckin(evt.id, code)
                    }
                    .setNegativeButton("Yopish", null)
                    .show()
            }.onFailure {
                Toast.makeText(this@EventsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun performCheckin(eventId: Int, code: String) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.eventAction(EventActionRequest(subAction = "checkin", eventId = eventId, ticketCode = code))
                Toast.makeText(this@EventsActivity, res.message ?: "Check-in bajarildi!", Toast.LENGTH_SHORT).show()
                loadEvents()
            }.onFailure {
                Toast.makeText(this@EventsActivity, RetrofitClient.parseError(it), Toast.LENGTH_LONG).show()
            }
        }
    }

    private fun cancelEvent(eventId: Int) {
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            runCatching {
                val res = api.eventAction(EventActionRequest(subAction = "cancel", eventId = eventId))
                Toast.makeText(this@EventsActivity, res.message ?: "Bekor qilindi", Toast.LENGTH_SHORT).show()
                loadEvents()
            }.onFailure {
                Toast.makeText(this@EventsActivity, RetrofitClient.parseError(it), Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun showCreateEventDialog() {
        pickedCoverUri = null
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(44, 24, 44, 8)
        }
        val etTitle = EditText(this).apply { hint = "Tadbir nomi" }
        val etDesc = EditText(this).apply { hint = "Tavsif" }
        val types = arrayOf("offline", "online")
        val typeLbls = arrayOf("📍 Offline uchrashuv", "🌐 Online efir / Webinar")
        val spType = Spinner(this).apply {
            adapter = ArrayAdapter(this@EventsActivity, android.R.layout.simple_spinner_dropdown_item, typeLbls)
        }
        val etLoc = EditText(this).apply { hint = "Manzil yoki havola" }
        val defaultDt = SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.US).format(Date(System.currentTimeMillis() + 86_400_000L))
        val etStarts = EditText(this).apply {
            hint = "Boshlanish (YYYY-MM-DD HH:MM)"
            setText(defaultDt)
        }
        val etCap = EditText(this).apply {
            hint = "Joylar soni (0 = cheksiz)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val etUzs = EditText(this).apply {
            hint = "Chipta narxi (so'm, 0 = bepul)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val etCoins = EditText(this).apply {
            hint = "Chipta narxi (tanga 🪙, ixtiyoriy)"
            inputType = android.text.InputType.TYPE_CLASS_NUMBER
        }
        val tvCover = TextView(this).apply {
            text = "🖼 Muqova tanlanmagan"
            textSize = 12.5f
            setPadding(0, 10, 0, 4)
        }
        coverLbl = tvCover
        val btnCover = Button(this).apply {
            text = "Muqova rasmi tanlash"
            setOnClickListener { coverPicker.launch("image/*") }
        }
        listOf(etTitle, etDesc, spType, etLoc, etStarts, etCap, etUzs, etCoins, tvCover, btnCover).forEach { box.addView(it) }
        val scroll = android.widget.ScrollView(this).apply { addView(box) }

        AlertDialog.Builder(this)
            .setTitle("📅 Yangi tadbir yaratish")
            .setView(scroll)
            .setPositiveButton("Yaratish") { _, _ ->
                val title = etTitle.text.toString().trim()
                val desc = etDesc.text.toString().trim()
                val starts = etStarts.text.toString().trim()
                if (title.length < 3 || desc.isEmpty() || starts.isEmpty()) {
                    Toast.makeText(this, "Nom, tavsif va sanani kiriting", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                val etype = types.getOrElse(spType.selectedItemPosition) { "offline" }
                val loc = etLoc.text.toString().trim()
                val cap = etCap.text.toString().toIntOrNull() ?: 0
                val uzs = etUzs.text.toString().toLongOrNull() ?: 0L
                val coins = etCoins.text.toString().toIntOrNull() ?: 0
                uploadEvent(title, desc, etype, loc, starts, cap, uzs, coins)
            }
            .setNegativeButton("Bekor", null)
            .show()
    }

    private fun uploadEvent(
        title: String,
        desc: String,
        etype: String,
        loc: String,
        starts: String,
        cap: Int,
        uzs: Long,
        coins: Int
    ) {
        val coverTemp = pickedCoverUri?.let { UploadHelper.copyUriToCacheFile(this, it, "evt_cov", 6L * 1024L * 1024L) }
        val api = RetrofitClient.getApiService(tokenManager)
        lifecycleScope.launch {
            try {
                val res = api.createEvent(
                    subAction = UploadHelper.textPart("create"),
                    title = UploadHelper.textPart(title),
                    description = UploadHelper.textPart(desc),
                    eventType = UploadHelper.textPart(etype),
                    locationText = UploadHelper.textPart(loc),
                    startsAt = UploadHelper.textPart(starts),
                    capacity = UploadHelper.textPart(cap.toString()),
                    priceUzs = UploadHelper.textPart(uzs.toString()),
                    priceCoins = UploadHelper.textPart(coins.toString()),
                    cover = coverTemp?.let { UploadHelper.filePart("cover", it.first, it.second) }
                )
                Toast.makeText(this@EventsActivity, res.message ?: "Tadbir yaratildi!", Toast.LENGTH_SHORT).show()
                loadEvents()
            } catch (e: Exception) {
                Toast.makeText(this@EventsActivity, RetrofitClient.parseError(e), Toast.LENGTH_LONG).show()
            } finally {
                coverTemp?.first?.delete()
            }
        }
    }

    private inner class EventsAdapter(
        private val onClick: (EventDto) -> Unit
    ) : RecyclerView.Adapter<EventsAdapter.Holder>() {

        private var list = emptyList<EventDto>()

        fun submit(items: List<EventDto>) {
            list = items
            notifyDataSetChanged()
        }

        inner class Holder(val b: ItemFeatureCardBinding) : RecyclerView.ViewHolder(b.root)

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): Holder =
            Holder(ItemFeatureCardBinding.inflate(LayoutInflater.from(parent.context), parent, false))

        override fun getItemCount(): Int = list.size

        override fun onBindViewHolder(holder: Holder, position: Int) {
            val e = list[position]
            val b = holder.b
            b.tvFeatureBadge.text = if (e.eventType == "online") "🌐 Online" else "📍 Offline"
            b.tvFeatureMetaTop.text = "@${e.organizerUsername} • ${e.goingCount} boradi"
            b.tvFeatureTitle.text = e.title
            b.tvFeatureSubtitle.text = "${e.startsAt} • ${e.locationText.ifBlank { "Online havola" }}\n${e.description}"

            val ticketText = e.myTicket?.let { " • ✅ Chiptangiz: ${it.ticketCode}" } ?: ""
            val priceText = when {
                e.priceUzs > 0 -> "${e.priceUzs} so'm"
                e.priceCoins > 0 -> "${e.priceCoins} 🪙"
                else -> "Bepul"
            }
            b.tvFeatureMeta.text = "$priceText$ticketText"

            if (!e.coverPath.isNullOrBlank()) {
                b.ivFeatureImage.visibility = View.VISIBLE
                b.ivFeatureImage.load(RetrofitClient.resolveUrl(e.coverPath, tokenManager)) { crossfade(true) }
            } else {
                b.ivFeatureImage.visibility = View.GONE
            }

            b.btnFeatureSecondary.visibility = View.GONE
            b.btnFeaturePrimary.visibility = View.VISIBLE
            b.btnFeaturePrimary.text = if (e.myTicket != null) "🎟 QR Chipta" else "Batafsil / RSVP"
            b.btnFeaturePrimary.setOnClickListener { onClick(e) }
            b.root.setOnClickListener { onClick(e) }
        }
    }
}
